<?php

namespace WebPOptimizer\Scanner\Walkers;

final class JsonWalker {

    private const FLAGS = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;

    public function process(string $value, callable $replacer): array {
        $data = json_decode($value, true);

        if ($data === null && trim($value) !== 'null') {
            $decoded = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $data = json_decode($decoded, true);

            if ($data === null && trim($decoded) !== 'null') {
                return ['changed' => false, 'value' => $value, 'refs' => [], 'error' => 'json_decode_failed'];
            }
        }

        $refs = [];
        $changed = $this->walk($data, $replacer, $refs);

        if (!$changed) {
            return ['changed' => false, 'value' => $value, 'refs' => $refs];
        }

        return ['changed' => true, 'value' => json_encode($data, self::FLAGS), 'refs' => $refs];
    }

    private function walk(&$node, callable $replacer, array &$refs): bool {
        $changed = false;

        if (is_string($node)) {
            $result = $replacer($node);
            if (!empty($result['changed'])) {
                $node = $result['value'];
                $refs = array_merge($refs, $result['refs']);
                $changed = true;
            }

            return $changed;
        }

        if (is_array($node)) {
            foreach (array_keys($node) as $key) {
                if (is_string($key)) {
                    $result = $replacer($key);
                    if (!empty($result['changed'])) {
                        $newKey = $result['value'];
                        $node[$newKey] = $node[$key];
                        unset($node[$key]);
                        $refs = array_merge($refs, $result['refs']);
                        $changed = true;
                        $key = $newKey;
                    }
                }

                if ($this->walk($node[$key], $replacer, $refs)) {
                    $changed = true;
                }
            }
        }

        return $changed;
    }
}
