<?php

namespace Tests\Unit;

use App\Support\NameMatch;
use PHPUnit\Framework\TestCase;

class NameMatchTest extends TestCase
{
    private const PEOPLE = [1 => 'Ba', 2 => 'Chị Ba Hòa', 3 => 'Bảo', 4 => 'Quán cơm Út Mười', 5 => 'Chú Tư', 6 => 'Cô Ba (quán cơm)'];

    private const GOODS = [1 => 'Cà chua', 2 => 'Cà tím', 3 => 'Su su', 4 => 'Su su VIP', 5 => 'Bắp cải', 6 => 'Cam'];

    public function test_core_drops_only_a_leading_title_and_keeps_single_word_names(): void
    {
        $this->assertSame('ba', NameMatch::core('Cô Ba'));
        $this->assertSame('tu', NameMatch::core('chú Tư'));
        $this->assertSame('nam', NameMatch::core('a Năm'));
        $this->assertSame('ba', NameMatch::core('Ba'));
        $this->assertSame('quan com ut muoi', NameMatch::core('Quán cơm Út Mười'));
    }

    public function test_exact_name_wins_over_looser_matches(): void
    {
        $this->assertSame(['keys' => [3], 'exact' => true], NameMatch::pick('su su', self::GOODS));
        $this->assertSame(['keys' => [1], 'exact' => true], NameMatch::pick('Ba', self::PEOPLE, true));
        // Dấu ngoặc trong tên lưu không làm mất khớp nguyên văn.
        $this->assertSame(['keys' => [6], 'exact' => true], NameMatch::pick('cô ba quán cơm', self::PEOPLE, true));
    }

    public function test_people_match_after_dropping_the_title_on_either_side(): void
    {
        // Không có ai tên đúng "Cô Ba": lấy những người có phần tên chính là "Ba".
        $this->assertSame(['keys' => [1], 'exact' => false], NameMatch::pick('cô Ba', self::PEOPLE, true));
        // Hỏi "Tư" ra khách lưu "Chú Tư".
        $this->assertSame(['keys' => [5], 'exact' => false], NameMatch::pick('Tư', self::PEOPLE, true));
        $this->assertSame(['keys' => [5], 'exact' => false], NameMatch::pick('anh Tư', self::PEOPLE, true));
    }

    public function test_whole_word_phrases_match_but_word_fragments_do_not(): void
    {
        $this->assertSame([1, 2], NameMatch::pick('cà', self::GOODS)['keys']);
        $this->assertSame([4], NameMatch::pick('Út Mười', self::PEOPLE, true)['keys']);
        // "ca" không khớp "cam", "ba" không khớp "Bảo".
        $this->assertNotContains(6, NameMatch::pick('ca', self::GOODS)['keys']);
        $others = array_diff_key(self::PEOPLE, [1 => true]);
        // Cả cụm "chị Ba" có trong một tên thì chỉ lấy tên đó.
        $this->assertSame([2], NameMatch::pick('chị Ba', $others, true)['keys']);
        // Không tên nào chứa "bà Ba": liệt kê mọi tên có từ "Ba" để người dùng chọn.
        $this->assertSame([2, 6], NameMatch::pick('bà Ba', $others, true)['keys']);
    }

    public function test_a_stall_is_found_by_code_or_name_whatever_place_word_comes_first(): void
    {
        $stalls = [1 => ['A1', 'Sạp A1'], 2 => ['A2', 'Sạp A2'], 3 => ['KL', 'Kho lạnh'], 4 => ['SL', 'Sạp lạnh']];
        // "A1 (Sạp A1)" là cách danh mục gửi AI ghi vựa, AI có thể gửi lại nguyên như vậy.
        foreach (['A1', 'a1', 'sạp A1', 'vựa a1', 'Kho A1', 'quầy hàng A1', 'A1 (Sạp A1)', 'Sạp A1 - A1'] as $said) {
            $this->assertSame([1], NameMatch::places($said, $stalls), $said);
        }
        // Tên khớp nguyên văn thắng tên chỉ khớp sau khi bỏ từ "kho", "sạp".
        $this->assertSame([3], NameMatch::places('kho lạnh', $stalls));
        $this->assertSame([3, 4], NameMatch::places('lạnh', $stalls));
        foreach (['A3', 'kho', 'sạp', '  ', 'A', 'A1 (Sạp A2)'] as $said) {
            $this->assertSame([], NameMatch::places($said, $stalls), $said);
        }
    }

    public function test_names_typed_without_spaces_and_whole_product_families_are_found(): void
    {
        $catalog = [1 => 'Su Su ( Su Báo)', 2 => 'Su Su (Dây - Xí Nghiệp)', 3 => 'Su Su (VIP)', 4 => 'Súp lơ', 5 => 'Cà chua (bi)', 6 => 'Cam', 7 => 'Su su'];
        // Gõ liền "susu", "cachua" vẫn ra, nhưng chỉ khi không có tên nào khớp chặt hơn.
        $this->assertSame([1, 2, 3, 7], NameMatch::pick('susu', $catalog)['keys']);
        $this->assertSame([5], NameMatch::pick('cachua', $catalog)['keys']);
        $this->assertSame([7], NameMatch::pick('su su', $catalog)['keys']);
        // Liệt kê cả nhóm: mọi tên chứa trọn cụm, kể cả tên khớp nguyên văn. "su" không kéo theo "Súp lơ".
        $this->assertSame([1, 2, 3, 7], NameMatch::containing('su su', $catalog));
        $this->assertSame([1, 2, 3, 7], NameMatch::containing('Su', $catalog));
        $this->assertSame([1, 2, 3, 7], NameMatch::containing('susu', $catalog));
        $this->assertSame([5], NameMatch::containing('cà chua', $catalog));
        $this->assertSame([], NameMatch::containing('xoài', $catalog));
        // Đủ các từ nhưng thiếu từ ở giữa hoặc đảo thứ tự.
        $this->assertSame([5], NameMatch::pick('cà bi', $catalog)['keys']);
        $this->assertSame([2], NameMatch::pick('su xí nghiệp', $catalog)['keys']);
        $this->assertSame([4], NameMatch::pick('mười quán cơm', self::PEOPLE, true)['keys']);
        $this->assertSame([], NameMatch::pick('bà Mười bán cơm', self::PEOPLE, true)['keys']);
        // Cụm ngắn không ghép liền: "cam" không thành "ca m...".
        $this->assertSame([6], NameMatch::containing('cam', $catalog));
    }

    public function test_typos_are_tolerated_only_for_longer_names_and_as_a_last_resort(): void
    {
        $this->assertSame(['keys' => [5], 'exact' => false], NameMatch::pick('bắp cảii', self::GOODS));
        $this->assertSame(['keys' => [4], 'exact' => false], NameMatch::pick('quan com ut muoii', self::PEOPLE, true));
        // Tên ngắn không đoán: "cam" không thành "cà", "tu" không thành "tú".
        $this->assertSame([], NameMatch::pick('can', self::GOODS)['keys']);
        $this->assertSame([], NameMatch::pick('xoài', self::GOODS)['keys']);
        $this->assertSame([], NameMatch::pick('   ', self::GOODS)['keys']);
    }
}
