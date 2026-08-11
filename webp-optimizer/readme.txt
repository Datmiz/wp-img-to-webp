=== WebP Optimizer ===
Contributors: webpoptimizer
Tags: images, webp, optimization, performance, converter
Requires at least: 6.0
Tested up to: 6.7
Requires PHP: 8.0
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Convierte, optimiza y reemplaza de forma segura las imágenes del sitio a WebP con escaneo completo, detección de usos, rollback y eliminación diferida.

== Description ==

WebP Optimizer convierte tus imágenes JPEG, PNG, GIF, BMP y TIFF a WebP de forma segura y en segundo plano.

Principales características:

* **Escaneo completo.** Detecta imágenes adjuntas, tamaños intermedios de WordPress, imágenes huérfanas en la carpeta de subidas y las referencias de cada imagen en posts, metadatos, opciones, términos y tablas personalizadas.
* **Procesamiento en cola.** El trabajo se ejecuta por lotes en segundo plano (WP Cron), sin bloquear el panel, con reanudación y límites de tiempo por ejecución.
* **Reemplazo seguro de URLs.** Sustituye las referencias originales por las nuevas `.webp` en contenido, metadatos (incluidos serializados y JSON), opciones, términos, usermeta, CSS/JS y tablas personalizadas. Guarda la referencia anterior para poder revertir.
* **Rollback completo.** Reviertes una imagen, un adjunto o todas las conversiones reversibles desde el panel o con WP-CLI.
* **Modo simulación.** Estimación de ahorro antes de convertir.
* **Eliminación diferida.** Programa la eliminación de los originales (7, 30, 90, 180 o 365 días) o elimínalos manualmente solo cuando existen WebP válidos y sin referencias pendientes.
* **Previsualización.** Compara original vs WebP antes de decidir.
* **Rendimiento.** Detección de imágenes animadas y con transparencia, umbral de tamaño mínimo, exclusión de rutas y extensiones, y calidad ajustable.
* **WP-CLI.** Comandos `wp webp scan`, `status`, `convert`, `rollback`, `cleanup` y `logs`.
* **Registro de actividad.** Logs de operaciones, conversiones y errores.

Requisitos: PHP 8.0+ y la extensión GD con soporte WebP o ImageMagick con soporte WebP.

== Installation ==

1. Sube la carpeta `webp-optimizer` a `/wp-content/plugins/` o instálala desde el repositorio.
2. Activa el plugin desde *Plugins*.
3. Ve a **WebP Optimizer → Escanear** y pulsa *Iniciar escaneo*.
4. Revisa las imágenes detectadas en **Imágenes** y pulsa *Convertir*.
5. Configura calidad, umbrales y la eliminación de originales en **Ajustes**.

== Frequently Asked Questions ==

= ¿Qué extensiones de imagen se convierten? =

JPEG, PNG, GIF (solo estático por defecto), BMP y TIFF.

= ¿Se puede deshacer la conversión? =

Sí. Mientras el archivo original exista, las imágenes convertidas o reemplazadas pueden revertirse desde **Imágenes** o con `wp webp rollback`.

= ¿Cuándo se eliminan los originales? =

Nunca de forma automática por defecto. Si activas *Eliminar originales* en Ajustes, se eliminarán tras el periodo elegido y solo si el WebP es válido y no hay referencias pendientes.

= ¿El plugin afecta al rendimiento del panel? =

No. Las operaciones se ejecutan en segundo plano mediante WP Cron en lotes con presupuesto de tiempo limitado.

= ¿Necesito un CDN o librería adicional? =

No. Usa GD o ImageMagick del propio servidor con soporte WebP.

== Changelog ==

= 1.0.0 =
* Versión inicial: escaneo, conversión, reemplazo de referencias, rollback, eliminación diferida, simulación, WP-CLI, logs y panel en español.

== Upgrade Notice ==

= 1.0.0 =
Primera versión.
