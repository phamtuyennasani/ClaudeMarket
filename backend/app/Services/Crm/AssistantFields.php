<?php

namespace App\Services\Crm;

/** Dùng chung định nghĩa trường để hiển thị, kiểm tra dữ liệu và dựng bản xem trước trên máy chủ. */
class AssistantFields
{
    /** @var list<array<string,mixed>> */
    public array $fields = [];

    /** @var array<string,mixed> */
    public array $defaults = [];

    /** @var list<string> */
    public array $info = [];

    /** @var array<mixed> */
    public array $versions = [];

    /** @param array<int|string,string> $options */
    public function add(string $key, string $label, mixed $value = null, string $type = 'text', bool $required = false, array $options = []): void
    {
        $this->fields[] = compact('key', 'label', 'type', 'required', 'options');
        $this->defaults[$key] = $value;
    }

    /** @param list<array<string,mixed>> $rows */
    public function table(string $key, string $label, self $columns, array $rows, int $max = 0, int $min = 0): void
    {
        $this->fields[] = ['type' => 'table', 'columns' => $columns->fields, 'empty' => $columns->defaults] + compact('key', 'label', 'max', 'min');
        $this->defaults[$key] = $rows;
    }

    /** @param list<array<string,mixed>> $fields
     * @param  array<string,mixed>  $defaults
     * @param  array<string,mixed>  $values
     * @return array{array<string,mixed>,list<string>}
     */
    public static function review(array $fields, array $defaults, array $values): array
    {
        if (array_diff_key($values, $defaults) || array_diff_key($defaults, $values)) {
            AssistantOperations::invalid('Trường dữ liệu không khớp. Vui lòng tải lại bản soạn.');
        }
        $input = $rows = [];
        foreach ($fields as $field) {
            $key = $field['key'];
            $v = $values[$key];
            $old = $defaults[$key];
            $label = $field['label'];
            $type = $field['type'];
            if ($type === 'table') {
                if (! is_array($v) || ! array_is_list($v) || ($field['max'] === 0 ? count($v) !== count($old) : count($v) > $field['max'] || count($v) < $field['min'])) {
                    AssistantOperations::invalid('Kiểm tra số dòng ở phần '.$label.'.');
                }
                $input[$key] = [];
                $seen = [];
                foreach ($v as $i => $line) {
                    if (! is_array($line)) {
                        AssistantOperations::invalid('Dòng không hợp lệ.');
                    }
                    $before = $old[$i] ?? $field['empty'];
                    if ($field['max'] > 0) {
                        $before = $field['empty'];
                        if (isset($line['id'])) {
                            $id = $line['id'];
                            if (! is_int($id) || isset($seen[$id]) || ($pos = array_search($id, array_column($old, 'id'), true)) === false) {
                                AssistantOperations::invalid('Dòng đã thay đổi, vui lòng chọn lại.');
                            }
                            $seen[$id] = true;
                            $before = $old[$pos];
                        }
                    }
                    [$item,$changes] = self::review($field['columns'], $before, $line);
                    $input[$key][] = $item;
                    $rows[] = $label.' '.($i + 1).' · '.implode(' · ', $changes);
                }
                if ($field['max'] > 0) {
                    foreach ($old as $i => $item) {
                        if (! isset($item['id']) || isset($seen[$item['id']])) {
                            continue;
                        }
                        [, $removed] = self::review($field['columns'], $item, $item);
                        $rows[] = 'Bỏ '.mb_strtolower($label).' '.($i + 1).' · '.implode(' · ', $removed);
                    }
                }

                continue;
            }
            if ($type === 'fixed') {
                if ($v !== $old) {
                    AssistantOperations::invalid('Dòng đã thay đổi, vui lòng tải lại.');
                }
                $input[$key] = $old;
                if ($label !== '') {
                    $rows[] = $field['options'][$old] ?? ($label.' '.$old);
                }

                continue;
            }
            if (is_string($v) && $type !== 'password') {
                $v = trim($v);
            }
            if ($v === '') {
                $v = null;
            }
            if ($field['required'] && ($v === null || $v === [])) {
                AssistantOperations::invalid('Vui lòng điền '.mb_strtolower($label).'.');
            }
            if ($type === 'multi') {
                if (! is_array($v) || ! array_is_list($v) || count($v) > count($field['options'])) {
                    AssistantOperations::invalid('Chọn lại '.$label.'.');
                }
                $chosen = [];
                foreach ($v as $id) {
                    if ((! is_string($id) && ! is_int($id)) || ! isset($field['options'][$id]) || isset($chosen[$id])) {
                        AssistantOperations::invalid('Chọn lại '.$label.'.');
                    }
                    $chosen[$id] = $field['options'][$id];
                }
                $input[$key] = array_keys($chosen);
                $rows[] = $label.' · '.(implode(', ', $chosen) ?: 'Không chọn');

                continue;
            }
            if ($v !== null) {
                $valid = match ($type) {
                    'select' => (is_string($v) || is_int($v)) && isset($field['options'][$v]),
                    'checkbox' => is_bool($v),
                    'number','money' => (is_int($v) || is_string($v)) && preg_match('/^\d{1,12}$/D', (string) $v),
                    'qty' => is_numeric($v) && preg_match('/^-?\d{1,9}(\.\d{1,3})?$/D', (string) $v),
                    'date' => is_string($v) && preg_match('/^\d{4}-\d\d-\d\d$/D', $v),
                    'time' => is_string($v) && preg_match('/^\d\d:\d\d$/D', $v),
                    default => is_string($v) && mb_strlen($v) <= ($key === 'api_key' ? 4096 : 500)
                };
                if (! $valid) {
                    AssistantOperations::invalid('Kiểm tra lại trường “'.$label.'”.');
                }
                if (in_array($type, ['number', 'money'], true)) {
                    $v = (int) $v;
                }
            }
            $input[$key] = $v;
            if ($v === null && $old === null) {
                continue;
            }
            $display = static fn ($x) => $x === null || $x === '' ? 'Để trống' : match ($type) {
                'select' => $field['options'][$x] ?? '—',
                'checkbox' => $x ? 'Có' : 'Không',
                'password' => '••••••••',
                'money' => number_format((int) $x, 0, ',', '.').' đ',
                default => (string) $x
            };
            $rows[] = $label.' · '.($old !== null && $display($old) !== $display($v) ? $display($old).' → ' : '').$display($v);
        }

        return [$input, $rows];
    }
}
