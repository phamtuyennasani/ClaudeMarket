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
            $name, true, 'customer',
        );
    }

    /**
     * Khách trong bảng và trong danh sách tên gần giống được ghi là "Tên · A1". AI có thể gửi lại nguyên nhãn đó,
     * nên tách mã vựa khỏi tên. Phần sau dấu "·" không phải vựa người hỏi được xem thì giữ nguyên chuỗi.
     *
     * @return array{string,int|null}
     */
    public static function labelled(User $user, string $name): array
    {
        if (preg_match('/^(.+?)\s*·\s*([^·]+)$/u', trim($name), $part)) {
            $stall = AssistantDirectory::stallId($user, trim($part[2]));
            if ($stall !== null) {
                return [trim($part[1]), $stall];
            }
        }

        return [$name, null];
    }

    /** @return array{ids:list<int>,exact:bool} */
    public static function products(string $name): array
    {
        return self::resolve(static fn (): Builder => Product::query(), $name, false, 'product');
    }

    /**
     * Mọi mặt hàng thuộc nhóm tên này, để liệt kê và đếm trong danh mục. Khác products() ở chỗ không dừng lại ở tên khớp nguyên văn.
     *
     * @return list<int>
     */
    public static function catalog(string $name): array
    {
        return array_map(intval(...), NameMatch::containing($name, Product::query()->limit(5000)->pluck('search_name', 'id')->all()));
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
     * @param  string|null  $kind  Loại đối tượng có cách gọi đã học (customer, product).
     * @return array{ids:list<int>,exact:bool}
     */
    private static function resolve(Closure $scope, string $name, bool $people, ?string $kind = null): array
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
        if (! $match['keys'] && $kind !== null && ($learned = MamCards::known($kind, $name))) {
            // Không tên nào khớp nhưng đây là cách gọi Mầm đã học. Vẫn lọc lại theo quyền và vựa của người hỏi.
            $match = ['keys' => $scope()->whereKey($learned)->pluck('id')->all(), 'exact' => false];
        }

        return ['ids' => array_map(intval(...), $match['keys']), 'exact' => $match['exact']];
    }
}
