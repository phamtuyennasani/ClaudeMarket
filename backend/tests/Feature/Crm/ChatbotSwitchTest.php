<?php

namespace Tests\Feature\Crm;

use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route as Router;
use Inertia\Testing\AssertableInertia;

/**
 * Công tắc MARKET_CHATBOT (config market.report_assistant). Tắt: nút Mầm và mục Trợ lý AI ở Cài đặt ẩn,
 * mọi đường dẫn của Mầm trả 404, thẻ hiểu biết không tính lại. Bộ test chung chạy với công tắc tắt (phpunit.xml).
 */
class ChatbotSwitchTest extends CrmWebTestCase
{
    /** @return list<Route> */
    private function chatbotRoutes(): array
    {
        return array_values(array_filter(
            Router::getRoutes()->getRoutes(),
            static fn (Route $route): bool => in_array('crm.chatbot', $route->gatherMiddleware(), true),
        ));
    }

    public function test_every_chatbot_route_is_behind_the_switch(): void
    {
        $names = array_map(static fn (Route $route): ?string => $route->getName(), $this->chatbotRoutes());

        $this->assertContains('crm.reports.ask', $names);
        foreach (Router::getRoutes()->getRoutes() as $route) {
            if (str_starts_with((string) $route->getName(), 'crm.reports.assistant.')) {
                $this->assertContains($route->getName(), $names, $route->getName().' chưa nằm sau công tắc chatbot.');
            }
        }
    }

    public function test_owner_gets_404_on_every_chatbot_route_when_off(): void
    {
        config(['market.report_assistant' => false]);
        $this->signIn($this->admin);

        foreach ($this->chatbotRoutes() as $route) {
            $uri = '/'.str_replace('{id}', '00000000-0000-4000-8000-000000000000', $route->uri());
            $method = strtolower($route->methods()[0]);
            $this->json($method, $uri)->assertNotFound();
        }
    }

    public function test_button_and_settings_section_are_hidden_when_off(): void
    {
        config(['market.report_assistant' => false]);
        $this->signIn($this->admin);

        $this->get('/settings')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('auth.features.report_assistant', false)
            ->where('auth.features.mam_v2', false)
            ->where('reportAi', null));
        $this->act('post', '/settings/ai', ['base_url' => 'https://1.1.1.1/v1', 'model' => 'test', 'api_key' => 'sample'])
            ->assertNotFound();
    }

    public function test_owner_reaches_the_chatbot_when_on(): void
    {
        config(['market.report_assistant' => true]);
        $this->signIn($this->admin);

        $this->get('/settings')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('auth.features.report_assistant', true)
            ->whereNot('reportAi', null));
        $this->getJson('/reports/assistant/menu')->assertOk();
    }

    public function test_nightly_cards_are_skipped_when_off(): void
    {
        config(['market.report_assistant' => false, 'market.mam_cards' => true]);

        $this->assertSame(0, Artisan::call('mam:cards'));
        $this->assertStringContainsString('MARKET_CHATBOT=false', Artisan::output());
        $this->assertDatabaseCount('mam_cards', 0);
    }
}
