<?php

namespace Tests\Feature;

use Tests\TestCase;

/** Tệp khai báo ứng dụng web: đủ thông tin để trình duyệt cho cài CRM, mở được khi chưa đăng nhập. */
class PwaManifestTest extends TestCase
{
    public function test_manifest_describes_an_installable_app_without_signing_in(): void
    {
        config(['app.name' => 'Chợ Đầu Mối']);

        $response = $this->get('/manifest.webmanifest')->assertOk();

        $this->assertStringStartsWith('application/manifest+json', (string) $response->headers->get('Content-Type'));
        $response->assertJson([
            'name' => 'Chợ Đầu Mối',
            'start_url' => '/',
            'scope' => '/',
            'display' => 'standalone',
            'theme_color' => '#0d8558',
        ]);

        $icons = collect($response->json('icons'));
        $this->assertTrue($icons->contains(fn (array $i): bool => $i['sizes'] === '512x512' && $i['purpose'] === 'any'));
        $this->assertTrue($icons->contains(fn (array $i): bool => $i['sizes'] === '512x512' && $i['purpose'] === 'maskable'));

        foreach ($icons as $icon) {
            $this->assertFileExists(public_path(ltrim($icon['src'], '/')));
        }
    }

    public function test_pages_link_the_manifest_and_the_leaf_icons(): void
    {
        $this->get('/login')->assertOk()
            ->assertSee('<link rel="manifest" href="/manifest.webmanifest">', false)
            ->assertSee('<meta name="theme-color" content="#0d8558">', false);
    }
}
