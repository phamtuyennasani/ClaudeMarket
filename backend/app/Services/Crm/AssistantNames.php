<?php

namespace App\Services\Crm;

use App\Models\Customer;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use App\Support\NameMatch;
use Closure;
use Illuminate\Database\Eloquent\Builder;

/**
 * Tìm bản ghi theo tên người dùng gõ trong chat: khớp nguyên văn trước, rồi bỏ từ xưng hô,
 * rồi khớp trọn từ, cuối cùng mới dò lỗi gõ. Phạm vi vựa và quyền được áp trước khi so tên.
 */
final class AssistantNames
{
    /** @return array{ids:list<int>,exact:bool} */
    public static function customers(User $user, ?int $stallId, string $name): array
    {
        return self::resolve(
            static fn (): Builder => CrmAccess::scope(Customer::query(), $user)->when($stallId, fn ($b, $id) => $b->where('stall_id', $id)),
            $name, true,
        );
    }

    /** @return array{ids:list<int>,exact:bool} */
    public static function products(string $name): array
    {
        return self::resolve(static fn (): Builder => Product::query(), $name, false);
    }

    /** @return array{ids:list<int>,exact:bool} */
    public static function suppliers(string $name): array
    {
        return self::resolve(static fn (): Builder => Supplier::query(), $name, true);
    }

    /** Câu báo cho người dùng khi kết quả không phải một tên khớp nguyên văn. */
    public static function note(string $kind, string $asked, int $found, bool $exact, string $first): ?string
    {
        if ($found > 1) {
            return 'Có '.$found.' '.$kind.' khớp tên “'.$asked.'”. Mình liệt kê cả để bạn đối chiếu. Nhắn thêm tên đầy đủ hoặc mã vựa nếu bạn cần xem riêng một mục.';
        }

        return $found === 1 && ! $exact
            ? 'Không có '.$kind.' tên đúng “'.$asked.'”. Mình lấy tên gần nhất là '.$first.'.'
            : null;
    }

    /**
     * @param  Closure():Builder<covariant \Illuminate\Database\Eloquent\Model>  $scope
     * @return array{ids:list<int>,exact:bool}
     */
    private static function resolve(Closure $scope, string $name, bool $people): array
    {
        $query = NameMatch::plain($name);
        if ($query === '') {
            return ['ids' => [], 'exact' => false];
        }
        // Mọi bậc khớp theo từ đều chứa phần tên chính, nên lọc trước ở cơ sở dữ liệu.
        $core = $people ? NameMatch::core($query) : $query;
        $like = '%'.str_replace(' ', '%', addcslashes($core, '%_\\')).'%';
        $match = NameMatch::pick($query, $scope()->where('search_name', 'like', $like)->limit(2000)->pluck('search_name', 'id')->all(), $people);
        if (! $match['keys']) {
            // Không tên nào chứa cụm cần tìm thì mới dò lỗi gõ trên cả phạm vi được xem.
            $match = NameMatch::pick($query, $scope()->limit(5000)->pluck('search_name', 'id')->all(), $people);
        }

        return ['ids' => array_map(intval(...), $match['keys']), 'exact' => $match['exact']];
    }
}
