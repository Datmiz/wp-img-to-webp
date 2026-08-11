<?php

namespace WebPOptimizer\Scanner\Walkers;

final class SerializedWalker {

    public function process($value, callable $replacer): array {
        if (!is_serialized($value)) {
            return ['changed' => false, 'value' => $value, 'refs' => []];
        }

        $data = @unserialize($value, ['allowed_classes' => false]);

        if ($data === false && $value !== 'b:0;') {
            return ['changed' => false, 'value' => $value, 'refs' => [], 'error' => 'unserialize_failed'];
        }

        $refs = [];
        $changed = $this->walk($data, $replacer, $refs);

        if (!$changed) {
            return ['changed' => false, 'value' => $value, 'refs' => $refs];
        }

        return ['changed' => true, 'value' => serialize($data), 'refs' => $refs];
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
