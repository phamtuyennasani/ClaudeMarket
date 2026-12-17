<?php

namespace App\Ai\Tools;

use App\Ai\Middleware\MamPlan;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use LogicException;

/** Công cụ SDK chỉ đăng ký đề xuất. Không có kết nối ghi, token duyệt hay hàm xác nhận. */
final readonly class CrmTool implements Tool
{
    /** @param  array<string,mixed>  $definition */
    public function __construct(private array $definition, private MamPlan $plan) {}

    public function name(): string
    {
        return $this->definition['name'];
    }

    public function description(): string
    {
        return $this->definition['description'];
    }

    public function handle(Request $request): string
    {
        $this->plan->propose($this->name(), $request->all());

        return 'Đã tiếp nhận đề xuất.';
    }

    /** @return array<string,Type> */
    public function schema(JsonSchema $schema): array
    {
        return self::properties($schema, $this->definition['parameters']);
    }

    /**
     * Dùng cùng danh mục đã lọc theo quyền cho mô hình và bước kiểm tra ở CRM.
     *
     * @param  array<string,mixed>  $spec
     * @return array<string,Type>
     */
    private static function properties(JsonSchema $schema, array $spec): array
    {
        $fields = [];
        foreach ($spec['properties'] as $key => $property) {
            $fields[$key] = self::field($schema, $property)->required(in_array($key, $spec['required'] ?? [], true));
        }

        return $fields;
    }

    /** @param  array<string,mixed>  $spec */
    private static function field(JsonSchema $schema, array $spec): Type
    {
        $field = match ($spec['type']) {
            'string' => $schema->string(),
            'number' => $schema->number(),
            'integer' => $schema->integer(),
            'boolean' => $schema->boolean(),
            'array' => $schema->array()->items(self::field($schema, $spec['items'])),
            'object' => $schema->object(self::properties($schema, $spec))->withoutAdditionalProperties(),
            default => throw new LogicException('Kiểu tham số CRM chưa được hỗ trợ.'),
        };
        if (isset($spec['description'])) {
            $field->description($spec['description']);
        }
        if (isset($spec['enum'])) {
            $field->enum($spec['enum']);
        }
        if (method_exists($field, 'min') && method_exists($field, 'max')) {
            $min = $spec['minimum'] ?? $spec['minLength'] ?? $spec['minItems'] ?? null;
            $max = $spec['maximum'] ?? $spec['maxLength'] ?? $spec['maxItems'] ?? null;
            if ($min !== null) {
                $field->min($min);
            }
            if ($max !== null) {
                $field->max($max);
            }
        }

        return $field;
    }
}
