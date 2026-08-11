#!/usr/bin/env bash
# Suite de pruebas de WebP Optimizer.
# Uso: bash tests/run.sh   (o ./tests/run.sh)
set -u

DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PHP="${PHP:-php}"

if ! command -v "$PHP" >/dev/null 2>&1; then
    echo "ERROR: no se encontró '$PHP'. Instala PHP 8.0+ o usa PHP=/ruta/al/php bash tests/run.sh" >&2
    exit 1
fi

total=0
failures=0

for test_file in "$DIR"/test_*.php; do
    name="$(basename "$test_file")"
    echo "== $name =="
    output="$("$PHP" "$test_file" 2>&1)"
    status=$?
    # Oculta warnings de stubs del entorno de pruebas.
    echo "$output" | grep -vE "^Warning:|^Undefined"
    if [ $status -ne 0 ]; then
        failures=$((failures + 1))
        echo ">> $name: SALIDA CON ERRORES (status $status)"
    fi
    total=$((total + 1))
    echo
done

echo "----------------------------------------"
if [ "$failures" -eq 0 ]; then
    echo "TODOS LOS TESTS OK ($total archivos)"
else
    echo "FALLOS: $failures de $total archivos"
fi
exit $((failures > 0 ? 1 : 0))
