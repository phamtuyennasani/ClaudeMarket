<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;

/**
 * Tệp khai báo ứng dụng web (PWA) của CRM: trình duyệt dựa vào đây để cho cài CRM thành ứng dụng
 * trên máy tính và điện thoại. Tên lấy theo APP_NAME; biểu tượng nằm ở public_html/icons.
 */
class PwaManifestController
{
    public function __invoke(): JsonResponse
    {
        $name = (string) config('app.name', 'Nông Sản Số');

        return response()->json([
            'id' => '/',
            'name' => $name,
            'short_name' => $name,
            'description' => 'Quản lý nhập hàng, tồn kho, bán hàng và công nợ của thương lái và các vựa.',
            'lang' => 'vi',
            'dir' => 'ltr',
            'start_url' => '/',
            'scope' => '/',
            'display' => 'standalone',
            'orientation' => 'any',
            'background_color' => '#f3f6f4',
            'theme_color' => '#0d8558',
            'categories' => ['business', 'productivity'],
            'icons' => [
                ['src' => '/icons/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => '/icons/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => '/icons/icon-maskable-192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'maskable'],
                ['src' => '/icons/icon-maskable-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
            ],
        ], options: JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            ->header('Content-Type', 'application/manifest+json')
            ->header('Cache-Control', 'public, max-age=86400');
    }
}
