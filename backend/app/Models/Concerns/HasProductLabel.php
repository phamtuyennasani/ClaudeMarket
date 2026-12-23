<?php

namespace App\Models\Concerns;

/**
 * Tên hàng kèm nhà cung cấp cho lô và dòng phiếu nhập: một sản phẩm có thể lấy của nhiều nhà cung cấp, chỉ ghi tên hàng
 * thì vựa không biết là hàng nào.
 */
trait HasProductLabel
{
    /** "Cà tím (Vườn rau Đà Lạt)"; không có nhà cung cấp thì chỉ "Cà tím". */
    public function productLabel(): string
    {
        $supplier = $this->supplier?->name;

        return $supplier === null || $supplier === '' ? $this->product->name : $this->product->name.' ('.$supplier.')';
    }
}
