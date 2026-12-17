<?php

namespace App\Services\Crm\Analytics;

use App\Models\User;
use App\Services\Crm\AssistantAgentTools;
use App\Services\Crm\AssistantHistory;
use App\Support\MarketTime;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/** Lập bảng duy nhất từ số liệu CRM đã trả. Cả biểu đồ và tệp Excel đều dùng bảng này. */
final class ReportPresentation
{
    public const LIFETIME = 10;

    /** @param array<string,mixed> $answer
     * @return array<string,mixed>
     */
    public static function attach(User $actor, array $answer): array
    {
        if (! AssistantAgentTools::copilot()) {
            return $answer;
        }
        if ($answer['kind'] === 'batch') {
            $answer['results'] = array_map(static fn ($part) => self::attach($actor, $part), $answer['results']);

            return $answer;
        }
        $sheet = self::sheet($answer);
        if ($sheet) {
            $payload = ['purpose' => 'mam_excel_v1', 'actor' => AssistantHistory::fingerprint($actor),
                'expires' => now()->addMinutes(self::LIFETIME)->timestamp, 'sheet' => $sheet];
            $compressed = gzdeflate(json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
            if ($compressed === false) {
                return $answer;
            }
            $sheet['ticket'] = Crypt::encryptString($compressed);
            $answer['presentation'] = $sheet;
        }

        return $answer;
    }

    /** @return array<string,mixed> */
    public static function verify(User $user, string $ticket): array
    {
        abort_unless(AssistantAgentTools::copilot(), 404);
        try {
            $data = Crypt::decryptString($ticket);
            $payload = json_decode(gzinflate($data, 4000000) ?: '', true, 16, JSON_THROW_ON_ERROR);
        } catch (DecryptException|\JsonException|\ErrorException) {
            abort(422);
        }
        abort_unless(($payload['purpose'] ?? null) === 'mam_excel_v1' && hash_equals(AssistantHistory::fingerprint($user), $payload['actor']), 403);
        abort_if($payload['expires'] <= now()->timestamp, 410);

        return $payload['sheet'];
    }

    private static function format(string $key): string
    {
        return match ($key) {
            'stock_qty','base_qty','reorder_qty' => 'quantity',
            'days_left' => 'days','growth_pct' => 'percent',
            default => str_ends_with($key, '_count') ? 'count' : 'money'
        };
    }

    /** @param array<string,mixed> $answer
     * @return array<string,mixed>|null
     */
    public static function sheet(array $answer): ?array
    {
        $kind = $answer['kind'];
        if (! in_array($kind, ['report', 'analysis'], true) && ! in_array($answer['resource'] ?? null, ['query_analytics', 'crm_outlook'], true)) {
            return null;
        }
        $rows = $columns = $keys = [];
        $total = 0;
        $scope = [$answer['scope'] ?? '', $answer['slot'] ?? ''];
        $warnings = $answer['warnings'] ?? [];
        $calendar = false;
        if ($kind === 'report') {
            $filters = $answer['filters'];
            $calendar = $filters['group'] === 'day';
            $keys[] = $filters['metric'];
            foreach ($answer['sections'] as $section) {
                $total += $section['count'];
                foreach ($section['rows'] as $row) {
                    $rows[] = $row + ['unit' => $section['unit']];
                }
            }
            if ($filters['group'] === 'summary') {
                $rows[] = ['label' => 'Tổng cộng'] + $answer['summary'];
                $total = 1;
            }
            if (! in_array($filters['group'], ['stock', 'debt'], true)) {
                $scope[] = $filters['from'].' – '.$filters['to'];
            }
            if ($answer['open_shifts'] > 0) {
                $warnings[] = 'Có ca đang mở, số liệu có thể thay đổi.';
            }
            foreach ($rows as $row) {
                foreach (array_intersect_key($row, MetricRegistry::LABELS) as $key => $value) {
                    $keys[] = $key;
                }
            }
        } elseif ($kind === 'analysis') {
            $calendar = $answer['group'] === 'day';
            $total = $answer['total'];
            $scope[] = $answer['from'].' – '.$answer['to'];
            if (! empty($answer['compare_from'])) {
                $scope[] = 'So với '.$answer['compare_from'].' – '.$answer['compare_to'];
            }
            $columns = $answer['columns'];
            foreach ($answer['rows'] as $row) {
                $rows[] = ['label' => $row['label'], 'unit' => $row['unit']] + $row['values'];
            }
        } else {
            $rows = $answer['values'];
            $keys = $answer['metrics'] ?? [];
            $columns = $answer['columns'] ?? [];
            $total = $answer['total_groups'] ?: count($rows);
            $calendar = ($answer['calendar'] ?? false) || in_array($answer['dimensions'] ?? [], [['day'], ['month']], true);
        }
        if (! $rows || count($rows) > 1000) {
            return null;
        }
        foreach (array_unique($keys) as $key) {
            if (isset(MetricRegistry::LABELS[$key])) {
                $columns[] = ['key' => $key, 'label' => MetricRegistry::LABELS[$key], 'format' => self::format($key)];
            }
        }
        if (! $columns) {
            return null;
        }
        $data = [];
        foreach ($rows as $row) {
            $values = [];
            foreach ($columns as $column) {
                $number = $row[$column['key']] ?? null;
                $values[] = is_int($number) || is_float($number) ? $number : null;
            }
            $data[] = ['label' => $row['label'], 'unit' => $row['unit'] ?? '', 'values' => $values];
        }
        if ($total > count($rows)) {
            $warnings[] = 'Kết quả giới hạn. Hiển thị '.count($rows).' trong '.$total.' dòng.';
        }

        return [
            'title' => $answer['title'], 'as_of' => $answer['as_of'] ?? MarketTime::now()->format('H:i d/m/Y'),
            'scope' => implode(' · ', array_filter($scope)), 'warnings' => array_values(array_unique($warnings)),
            'columns' => $columns, 'rows' => $data, 'calendar' => $calendar, 'total' => $total,
        ];
    }
}
