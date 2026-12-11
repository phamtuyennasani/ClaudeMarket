# ClaudeMarket

Hệ thống quản lý cho một đầu mối rau củ và các sạp đại lý trong chợ đầu mối.

| Thư mục | Nội dung |
|---|---|
| `backend/` | Laravel 13: API cho app của sạp (`/api/v1`) và CRM web cho đầu mối (Inertia, Vue 3). Tài liệu API: `backend/docs/api-app-sap.md` |
| `ClaudeMarket-thiet-ke-081226/` | Plan chức năng (`PLAN_CRM_FLUTTER_V2.md`), tài liệu giao diện CRM và ba bộ mẫu: CRM, app điện thoại, app tablet |
| `app_sap/` | App Flutter của sạp, điện thoại và tablet, dựng theo Figma "ClaudeMarket - App sạp (tablet và điện thoại)". Lấy dữ liệu từ API `/api/v1` của `backend/`. Xem `app_sap/README.md` |
| `TIEN_DO_CRM.md` | Tiến độ: phần đã làm, đang dở và chưa làm |

## Triển khai

Push lên `main` có đổi mã trong `backend/` thì GitHub Actions (`.github/workflows/deploy-crm.yml`) dựng giao diện và đẩy CRM lên https://app.clawfree.io.vn. Cần secret `VPS_SSH_KEY` trong repo. Khóa này chỉ chạy được các lệnh trong `deploy/vps/` trên VPS; cách cài ghi ở đầu `deploy/vps/app-clawfree-deploy`.

## Chạy thử

```bash
cd backend
composer install
npm install
cp .env.example .env
php artisan key:generate
php artisan migrate:fresh --seed
php artisan test
```

Đặt `MARKET_DEMO_PASSWORD` trong `.env` trước khi chạy seeder để cố định mật khẩu của các tài khoản mẫu.
