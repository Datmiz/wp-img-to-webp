(function ($) {
    'use strict';

    var webpo = window.webpo || {};

    function api(action, data, done) {
        var payload = $.extend({}, data || {}, { action: action, nonce: webpo.nonce });
        $.post(webpo.ajaxUrl, payload, function (response) {
            if (done) {
                done(response);
            }
        }).fail(function () {
            if (done) {
                done({ success: false, data: { message: webpo.i18n.error } });
            }
        });
    }

    function note(el, text) {
        if (el && el.length) {
            el.text(text).css('color', '#2271b1');
        }
    }

    var pollTimer = null;

    function pollStatus(finalText) {
        if (pollTimer) {
            clearInterval(pollTimer);
        }
        pollTimer = setInterval(function () {
            api('webpo_status', {}, function (res) {
                if (!res.success) {
                    return;
                }
                updateProgress(res.data.op, res.data.stats);
                if (!res.data.op) {
                    clearInterval(pollTimer);
                    pollTimer = null;
                    if (finalText) {
                        $('.webpo-progress-text').text(finalText);
                    }
                }
            });
        }, 3000);
    }

    function updateProgress(op, stats) {
        var pct = 0;
        var text = '';

        if (op && op.total > 0) {
            pct = Math.min(100, Math.round((op.done / op.total) * 100));
            text = op.done + ' / ' + op.total;
        } else if (op) {
            text = '…';
        }

        $('.webpo-progress-bar').css('width', pct + '%');
        $('.webpo-progress-text').text(text);
        $('.webpo-progress-detail').text(op ? 'Job #' + op.id + ' · ' + op.type : '');
    }

    function refreshDashboard() {
        setTimeout(function () {
            window.location.reload();
        }, 1200);
    }

    function selectedIds() {
        var ids = [];
        $('.webpo-select:checked').each(function () {
            ids.push($(this).val());
        });
        return ids;
    }

    $(function () {
        if ($('.webpo-op-status').length || $('#webpo-scan-progress').is(':visible')) {
            pollStatus();
        }

        $('.webpo-start-scan').on('click', function () {
            var btn = $(this);
            api('webpo_start_scan', {}, function (res) {
                if (res.success) {
                    $('#webpo-scan-progress').show();
                    $('.webpo-progress-text').text('…');
                    note($('.webpo-scan-result'), webpo.i18n.started);
                    btn.prop('disabled', true);
                    pollStatus();
                }
            });
        });

        $(document).on('click', '.webpo-cancel-op', function () {
            if (!confirm($(this).data('confirm'))) {
                return;
            }
            api('webpo_cancel_op', {}, function () {
                refreshDashboard();
            });
        });

        $('.webpo-select-all').on('change', function () {
            $('.webpo-select').prop('checked', $(this).is(':checked'));
        });

        $('.webpo-bulk-apply').on('click', function () {
            var action = $('#webpo-bulk-action').val();
            var ids = selectedIds();
            var base = {
                file_ids: ids
            };

            if (action === '') {
                return;
            }

            if (ids.length === 0 && action !== 'convert') {
                alert(webpo.i18n.selectFirst);
                return;
            }

            var confirms = {
                convert: webpo.i18n.confirmConvert,
                dryrun: '¿Estimar ahorro de las imágenes seleccionadas?',
                rollback: webpo.i18n.confirmRollback,
                schedule_delete: '¿Programar la eliminación del original de las imágenes seleccionadas?',
                delete_now: webpo.i18n.confirmDelete
            };

            if (!confirm(confirms[action])) {
                return;
            }

            var ajaxAction = {
                convert: 'webpo_convert',
                dryrun: 'webpo_dryrun',
                rollback: 'webpo_rollback',
                schedule_delete: 'webpo_schedule_delete',
                delete_now: 'webpo_delete_now'
            }[action];

            api(ajaxAction, base, function (res) {
                if (!res.success) {
                    alert((res.data && res.data.message) || webpo.i18n.error);
                    return;
                }
                note($('.webpo-bulk-note'), webpo.i18n.started);
                refreshDashboard();
            });
        });

        $(document).on('click', '.webpo-view-usages', function (e) {
            e.preventDefault();
            var fileId = $(this).data('file-id');
            api('webpo_usages', { file_id: fileId }, function (res) {
                var html = '<table class="widefat striped"><thead><tr><th>Ubicación</th><th>Campo</th><th>Tipo</th><th>Estado</th></tr></thead><tbody>';
                if (res.success) {
                    $.each(res.data.usages, function (i, u) {
                        html += '<tr><td>' + (u.link ? '<a href="' + u.link + '" target="_blank">' + u.label + '</a>' : u.label) + '</td><td>' + u.field + '</td><td>' + u.type + '</td><td>' + u.status + '</td></tr>';
                    });
                }
                html += '</tbody></table>';
                openModal(html);
            });
        });

        $(document).on('click', '.webpo-preview', function (e) {
            e.preventDefault();
            var fileId = $(this).data('file-id');
            openModal('<p>Cargando…</p>');
            api('webpo_preview', { file_id: fileId }, function (res) {
                if (!res.success) {
                    $('#webpo-modal .webpo-modal-content').html('<p>' + webpo.i18n.error + '</p>');
                    return;
                }
                var d = res.data;
                var webpImg = d.webp_data ? '<img src="' + d.webp_data + '" alt="" />' : '<p>Sin preview</p>';
                var html =
                    '<h3>Original vs WebP</h3>' +
                    '<div class="webpo-preview-compare">' +
                    '<div><strong>Original</strong><br />' + formatSize(d.original_size) + '<br /><img src="' + d.original_url + '" alt="" /></div>' +
                    '<div><strong>WebP (Q' + d.quality + ')</strong><br />' + formatSize(d.webp_size) + '<br />' + webpImg + '</div>' +
                    '</div>' +
                    '<p><strong>Ahorro: ' + d.savings_pct + '%</strong></p>' +
                    '<p>Dimensiones: ' + d.original_width + ' × ' + d.original_height + '</p>';
                $('#webpo-modal .webpo-modal-content').html(html);
            });
        });

        $('.webpo-clear-logs').on('click', function () {
            if (!confirm('¿Vaciar todos los logs?')) {
                return;
            }
            api('webpo_clear_logs', {}, function () {
                window.location.reload();
            });
        });

        $('.webpo-tool-retry-failed').on('click', function () {
            if (!confirm('¿Reintentar las imágenes con error?')) {
                return;
            }
            api('webpo_retry_failed', {}, function (res) {
                note($('.webpo-bulk-note'), 'Reintentadas: ' + (res.data ? res.data.retried : 0));
                refreshDashboard();
            });
        });

        $('.webpo-tool-dryrun').on('click', function () {
            api('webpo_dryrun', {}, function (res) {
                if (res.success) {
                    note($('.webpo-bulk-note'), webpo.i18n.started);
                }
            });
        });

        $('.webpo-tool-rollback-all').on('click', function () {
            if (!confirm($(this).data('confirm'))) {
                return;
            }
            api('webpo_rollback', { all: true }, function (res) {
                if (res.success) {
                    note($('.webpo-bulk-note'), webpo.i18n.started);
                    refreshDashboard();
                }
            });
        });

        $('.webpo-tool-delete-all').on('click', function () {
            if (!confirm($(this).data('confirm'))) {
                return;
            }
            api('webpo_delete_all', {}, function (res) {
                if (res.success) {
                    var s = res.data.summary;
                    note($('.webpo-bulk-note'), 'Eliminadas: ' + s.deleted + ', errores: ' + s.failed);
                    refreshDashboard();
                } else {
                    alert((res.data && res.data.message) || webpo.i18n.error);
                }
            });
        });

        $(document).on('click', '.webpo-modal-close', function () {
            $('#webpo-modal').hide();
        });
        $(document).on('click', '#webpo-modal', function (e) {
            if (e.target === this) {
                $('#webpo-modal').hide();
            }
        });
    });

    function openModal(html) {
        var modal = $('#webpo-modal');
        modal.find('.webpo-modal-content').html(html);
        modal.show();
    }

    function formatSize(bytes) {
        bytes = Number(bytes) || 0;
        if (bytes < 1024) return bytes + ' B';
        var units = ['KB', 'MB', 'GB'];
        var i = -1;
        do {
            bytes = bytes / 1024;
            i++;
        } while (bytes >= 1024 && i < units.length - 1);
        return bytes.toFixed(1) + ' ' + units[i];
    }

})(jQuery);
