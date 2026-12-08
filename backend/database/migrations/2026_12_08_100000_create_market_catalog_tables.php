<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stalls', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name');
            $table->string('note', 500)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('email')->nullable()->change();
            $table->string('phone', 20)->nullable()->unique();
            $table->string('role', 30)->default('stall_staff');
            $table->foreignId('stall_id')->nullable()->constrained('stalls')->nullOnDelete();
            $table->boolean('is_active')->default(true);
            // Quyền trên CRM của nhân viên đầu mối: mỗi chức năng một mức 0 (không), 1 (chỉ xem), 2 (được thao tác).
            $table->json('crm_permissions')->nullable();
            $table->string('permission_template', 20)->nullable();
            // Quyền riêng: thấy giá vốn và lợi nhuận đầu mối.
            $table->boolean('can_view_cost')->default(false);
            // "all": mọi sạp kể cả sạp tạo sau; "selected": chỉ các sạp trong bảng crm_user_stalls.
            $table->string('stall_scope', 10)->default('all');
            $table->timestamp('last_login_at')->nullable();
            $table->string('last_login_device', 30)->nullable();
            $table->timestamp('password_changed_at')->nullable();
        });

        Schema::create('crm_user_stalls', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('stall_id')->constrained()->cascadeOnDelete();
            $table->primary(['user_id', 'stall_id']);
        });

        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name');
            $table->string('search_name')->index();
            $table->string('phone', 20)->nullable();
            $table->string('address')->nullable();
            $table->string('note', 500)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::table('personal_access_tokens', function (Blueprint $table) {
            $table->string('device_type', 20)->nullable();
            $table->string('platform', 20)->nullable();
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('search_name')->index();
            // Đơn vị gốc để giữ tồn: "kg" với hàng cân, hoặc đơn vị đếm như "bó".
            $table->string('base_unit', 20)->default('kg');
            $table->string('note', 500)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('product_packagings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('label', 60);
            $table->string('unit_name', 20);
            // Một quy cách bằng bao nhiêu đơn vị gốc, ví dụ thùng 20 kg là 20.
            $table->decimal('base_qty', 12, 3);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stall_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('search_name')->index();
            $table->string('phone', 20)->nullable();
            $table->string('note', 500)->nullable();
            // Nợ cộng dồn theo khách tại sạp, đơn vị đồng. Chỉ đổi qua sổ nợ.
            $table->bigInteger('debt_balance')->default(0);
            $table->timestamp('last_collected_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['stall_id', 'is_active']);
            $table->index(['stall_id', 'phone']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customers');
        Schema::dropIfExists('product_packagings');
        Schema::dropIfExists('products');

        Schema::table('personal_access_tokens', function (Blueprint $table) {
            $table->dropColumn(['device_type', 'platform']);
        });

        Schema::dropIfExists('suppliers');
        Schema::dropIfExists('crm_user_stalls');
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('stall_id');
            $table->dropUnique(['phone']);
            $table->dropColumn([
                'phone', 'role', 'is_active', 'crm_permissions', 'permission_template', 'can_view_cost',
                'stall_scope', 'last_login_at', 'last_login_device', 'password_changed_at',
            ]);
        });

        Schema::dropIfExists('stalls');
    }
};
