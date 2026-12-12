<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Vite;
use Illuminate\Support\Facades\Vite as ViteFacade;
use Illuminate\Support\HtmlString;
use Tests\TestCase;

/**
 * Header Link (tệp Vite tải trước) chỉ giữ vài tệp đầu: để nguyên thì trang nhiều tệp JS làm tổng
 * header vượt bộ đệm 4KB mặc định của nginx và bị trả 502 "upstream sent too big header".
 */
class PreloadLinkHeaderTest extends TestCase
{
    use RefreshDatabase;

    public function test_link_header_lists_at_most_eight_preloaded_assets(): void
    {
        ViteFacade::clearResolvedInstance();
        $this->swap(Vite::class, new class extends Vite
        {
            public function __invoke($entrypoints, $buildDirectory = null)
            {
                return new HtmlString('');
            }

            public function preloadedAssets()
            {
                $assets = [];
                for ($i = 1; $i <= 25; $i++) {
                    $assets["https://app.test/build/assets/chunk-{$i}.js"] = ['rel="modulepreload"'];
                }

                return $assets;
            }
        });

        $link = (string) $this->get('/login')->assertOk()->headers->get('Link');

        $this->assertSame(8, substr_count($link, 'rel="modulepreload"'));
        $this->assertStringContainsString('chunk-1.js', $link);
        $this->assertStringNotContainsString('chunk-9.js', $link);
    }
}
