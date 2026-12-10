<?php

namespace Tests\Feature;

use Tests\Feature\Crm\CrmWebTestCase;

/**
 * Giao diện sáng, tối, tự động: cookie "appearance" do nút trên thanh trên ghi, HandleAppearance đọc
 * để gắn sẵn lớp .dark vào <html> cho trang không nháy trắng trước khi tối.
 */
class AppearanceTest extends CrmWebTestCase
{
    public function test_without_cookie_the_page_follows_the_operating_system(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('<html lang="vi" class="">', false)
            ->assertSee("var appearance = 'system';", false);
    }

    public function test_dark_choice_marks_the_html_element_before_scripts_run(): void
    {
        $this->withUnencryptedCookie('appearance', 'dark')
            ->get(route('login'))
            ->assertOk()
            ->assertSee('<html lang="vi" class="dark">', false)
            ->assertSee("var appearance = 'dark';", false);
    }

    public function test_light_choice_keeps_the_light_theme(): void
    {
        $this->withUnencryptedCookie('appearance', 'light')
            ->get(route('login'))
            ->assertOk()
            ->assertSee('<html lang="vi" class="">', false)
            ->assertSee("var appearance = 'light';", false);
    }

    public function test_unknown_cookie_value_falls_back_to_system_and_is_not_printed(): void
    {
        $this->withUnencryptedCookie('appearance', "dark';alert(1);//")
            ->get(route('login'))
            ->assertOk()
            ->assertSee("var appearance = 'system';", false)
            ->assertDontSee('alert(1)', false);
    }
}
