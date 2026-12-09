<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { confirm } from '@/composables/useConfirm';
import { IconLeaf, IconLogout, IconUpDown } from '@/lib/icons';
import { NAV, canOpen } from '@/lib/nav';
import type { NavEntry } from '@/lib/nav';
import { logout } from '@/routes';

// Thanh bên rộng 280px (bộ mẫu là 240px, đã nới theo yêu cầu): tên đầu mối, các mục theo nhóm, số việc chờ bên phải mục,
// ô tài khoản và nút đăng xuất ở dưới cùng. Thu gọn thì chỉ còn biểu tượng.
defineProps<{ collapsed: boolean }>();
const emit = defineEmits<{ navigate: [] }>();

const page = usePage();
const auth = computed(() => page.props.auth);
const todo = computed(() => page.props.nav.todo ?? {});

const groups = computed(() =>
    NAV.map((group) => ({
        title: group.title,
        items: group.items.filter((item) => canOpen(auth.value, item.feature)),
    })).filter((group) => group.items.length > 0),
);

const activeStalls = computed(
    () => (auth.value.stalls ?? []).filter((s) => s.is_active).length,
);

const path = computed(() => page.url.split('?')[0]);

function isActive(item: NavEntry): boolean {
    return item.href === '/'
        ? path.value === '/'
        : path.value === item.href || path.value.startsWith(`${item.href}/`);
}

function badge(item: NavEntry): number {
    return (item.badge ?? []).reduce(
        (sum, key) => sum + (todo.value[key] ?? 0),
        0,
    );
}

const initials = computed(() => {
    const words = (auth.value.user?.name ?? '').trim().split(/\s+/);

    return words
        .slice(-2)
        .map((word) => word.charAt(0))
        .join('')
        .toUpperCase();
});

async function signOut() {
    const ok = await confirm({
        title: 'Đăng xuất khỏi CRM?',
        body: 'Anh cần nhập lại số điện thoại và mật khẩu để vào lại.',
        icon: IconLogout,
        confirmText: 'Đăng xuất',
    });

    if (ok) {
        router.flushAll();
        router.post(logout().url);
    }
}
</script>

<template>
    <nav
        aria-label="Điều hướng chính"
        class="flex h-full flex-col gap-0.5 overflow-y-auto border-r border-border bg-white p-3"
    >
        <div
            class="mb-2 flex flex-none items-center gap-2.5 rounded-[10px] bg-canvas p-2 text-ink-4"
            :class="{ 'justify-center': collapsed }"
        >
            <span
                class="flex size-8 flex-none items-center justify-center rounded-[9px] bg-brand text-white"
            >
                <IconLeaf width="18" height="18" />
            </span>
            <span v-if="!collapsed" class="min-w-0 flex-1 leading-[1.3]">
                <span class="block truncate text-sm font-semibold text-ink">
                    {{ page.props.name }}
                </span>
                <span class="block text-xs">
                    {{ activeStalls }} sạp đang hoạt động
                </span>
            </span>
            <IconUpDown v-if="!collapsed" width="14" height="14" />
        </div>

        <template v-for="group in groups" :key="group.title ?? 'top'">
            <div
                v-if="group.title && !collapsed"
                class="flex-none px-2.5 pt-3.5 pb-[5px] text-xs font-medium text-ink-4"
            >
                {{ group.title }}
            </div>
            <div
                v-else-if="group.title"
                class="mx-2 my-2 flex-none border-t border-line"
            />
            <Link
                v-for="item in group.items"
                :key="item.href"
                :href="item.href"
                :title="collapsed ? item.title : undefined"
                :aria-current="isActive(item) ? 'page' : undefined"
                class="flex h-[34px] flex-none items-center gap-2.5 rounded-lg px-2.5 text-[13.5px]"
                :class="[
                    isActive(item)
                        ? 'bg-brand-soft font-semibold text-brand-strong'
                        : 'text-ink-2 hover:bg-hover hover:text-ink',
                    collapsed ? 'justify-center px-0' : '',
                ]"
                @click="emit('navigate')"
            >
                <span class="relative flex flex-none">
                    <component :is="item.icon" />
                    <span
                        v-if="collapsed && badge(item) > 0"
                        class="absolute -top-1 -right-1 size-2 rounded-full bg-[#c2410c]"
                    />
                </span>
                <template v-if="!collapsed">
                    <span class="truncate">{{ item.title }}</span>
                    <span
                        v-if="badge(item) > 0"
                        class="ml-auto rounded-[9px] bg-warn-bg px-[7px] py-px text-[11px] font-semibold text-warn-fg"
                    >
                        {{ badge(item) }}
                    </span>
                </template>
            </Link>
        </template>

        <div class="mt-auto flex-none pt-3.5">
            <div
                class="flex items-center gap-2.5 rounded-[10px] bg-canvas p-2"
                :class="{ 'flex-col': collapsed }"
            >
                <!-- Bấm vào tên để mở trang Tài khoản của tôi. -->
                <Link
                    href="/account"
                    title="Tài khoản của tôi"
                    :aria-current="path === '/account' ? 'page' : undefined"
                    class="group flex min-w-0 items-center gap-2.5 rounded-lg"
                    :class="{ 'flex-1': !collapsed }"
                    data-test="account-link"
                    @click="emit('navigate')"
                >
                    <span
                        class="flex size-8 flex-none items-center justify-center rounded-full bg-brand text-xs font-semibold text-white"
                    >
                        {{ initials }}
                    </span>
                    <span
                        v-if="!collapsed"
                        class="min-w-0 flex-1 leading-[1.3]"
                    >
                        <span
                            class="block truncate text-[13.5px] font-semibold text-ink group-hover:text-brand-strong"
                        >
                            {{ auth.user?.name }}
                        </span>
                        <span class="block truncate text-xs text-ink-4">
                            {{ auth.user?.role_label }}
                        </span>
                    </span>
                </Link>
                <button
                    type="button"
                    class="flex size-[30px] flex-none items-center justify-center rounded-lg text-ink-4 hover:bg-white hover:text-danger-fg"
                    aria-label="Đăng xuất"
                    title="Đăng xuất"
                    data-test="logout-button"
                    @click="signOut"
                >
                    <IconLogout />
                </button>
            </div>
        </div>
    </nav>
</template>
