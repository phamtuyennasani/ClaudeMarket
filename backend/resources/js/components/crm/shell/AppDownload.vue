<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { onClickOutside } from '@vueuse/core';
import { computed, ref, watch } from 'vue';
import { dateTime, fileSize } from '@/lib/format';
import { IconCheck, IconDownload, IconTablet } from '@/lib/icons';
import { APP_RELEASE_QUERY } from '@/lib/notifications';

// Nút "App vựa" trên thanh trên: tải bản APK mới nhất của app vựa ngay từ CRM, khỏi gửi file qua Zalo.
// GitHub dựng xong APK thì chép lên máy chủ kèm tệp thông tin; máy chủ đưa bản đang có vào `app_release`.
// Có bản chưa xem thì nút có chấm đỏ; mở bảng là coi như đã biết. Bấm thông báo "Có bản app vựa mới" thì
// CRM mở trang kèm ?app_release=1 và bảng này tự mở.
const SEEN_KEY = 'crm:app-release-seen';

const page = usePage();
const root = ref<HTMLElement | null>(null);
const open = ref(false);
const copied = ref(false);
/** Bảng đang mở cho một bản chưa xem: giữ nhãn "Bản mới" tới khi đóng. */
const showNew = ref(false);

const release = computed(() => page.props.app_release ?? null);

function readSeen(): string | null {
    try {
        return window.localStorage.getItem(SEEN_KEY);
    } catch {
        return null;
    }
}

const seen = ref(typeof window === 'undefined' ? null : readSeen());
const fresh = computed(
    () => release.value !== null && release.value.key !== seen.value,
);

function markSeen() {
    if (!release.value) {
        return;
    }

    seen.value = release.value.key;

    try {
        window.localStorage.setItem(SEEN_KEY, release.value.key);
    } catch {
        // Trình duyệt chặn lưu thì chấm đỏ hiện lại ở lần tải trang sau, không sao.
    }
}

function show() {
    showNew.value = fresh.value;
    copied.value = false;
    open.value = true;
    markSeen();
}

function close() {
    open.value = false;
}

onClickOutside(root, close);

// Bấm thông báo có bản mới: đường dẫn mang ?app_release=1 thì mở bảng luôn.
watch(
    () => page.url,
    (url) => {
        const query = url.split('?')[1] ?? '';

        if (
            release.value &&
            new URLSearchParams(query).has(APP_RELEASE_QUERY)
        ) {
            show();
        } else {
            close();
        }
    },
    { immediate: true },
);

const name = computed(() => {
    const r = release.value;

    if (!r) {
        return '';
    }

    if (r.version && r.build) {
        return `Phiên bản ${r.version}, bản dựng số ${r.build}`;
    }

    return r.build ? `Bản dựng số ${r.build}` : 'Bản mới nhất trên máy chủ';
});

/** Đường dẫn đầy đủ để gửi cho vựa, không kèm tham số chống đệm. */
const shareUrl = computed(() =>
    release.value && typeof window !== 'undefined'
        ? window.location.origin + release.value.url.split('?')[0]
        : '',
);

async function copyLink() {
    try {
        await navigator.clipboard.writeText(shareUrl.value);
        copied.value = true;
    } catch {
        copied.value = false;
    }
}

// Trên điện thoại nút này ẩn, bảng mở từ nút Tiện ích (MoreMenu).
defineExpose({ show, fresh });
</script>

<template>
    <div v-if="release" ref="root" class="relative flex-none max-sm:contents">
        <button
            type="button"
            class="relative flex h-9 items-center gap-1.5 rounded-lg border border-border bg-card px-2.5 text-[13px] font-medium text-ink-2 hover:bg-hover max-sm:hidden"
            :title="
                fresh
                    ? 'Có bản app vựa mới, bấm để tải APK'
                    : 'Tải APK app vựa mới nhất'
            "
            :aria-label="fresh ? 'App vựa, có bản mới chưa xem' : 'Tải app vựa'"
            :aria-expanded="open"
            data-test="app-download"
            @click="open ? close() : show()"
            @keydown.esc="close"
        >
            <IconTablet />
            <span class="hidden xl:inline">App vựa</span>
            <span
                v-if="fresh"
                class="absolute -top-[4px] -right-[4px] size-2.5 rounded-full border-2 border-card bg-alert"
                aria-hidden="true"
            />
        </button>

        <div
            v-if="open"
            class="crm-pop absolute top-[46px] right-0 z-50 w-[330px] max-w-[calc(100vw-24px)] rounded-[14px] border border-border bg-card p-4 text-left text-[13px] leading-normal text-ink shadow-[0_18px_44px_rgba(16,41,31,0.2)] max-md:fixed max-md:top-14 max-md:right-3 max-sm:left-3 max-sm:w-auto"
        >
            <div class="flex items-center gap-2">
                <span class="font-semibold">App cho vựa (Android)</span>
                <span
                    v-if="showNew"
                    class="rounded-md bg-brand-soft px-1.5 py-px text-[11px] font-semibold text-brand-strong"
                >
                    Bản mới
                </span>
            </div>
            <div class="mt-1 text-ink-2" data-test="app-download-name">
                {{ name }}
            </div>
            <div class="text-xs text-ink-3">
                <template v-if="release.built_at">
                    Dựng lúc {{ dateTime(release.built_at) }},
                </template>
                {{ fileSize(release.size) }}
            </div>

            <a
                :href="release.url"
                download="app-sap.apk"
                class="crm-btn crm-btn-primary mt-3 w-full justify-center"
                data-test="app-download-link"
                @click="markSeen"
            >
                <IconDownload />
                Tải APK
            </a>
            <button
                type="button"
                class="crm-btn crm-btn-secondary mt-2 w-full justify-center"
                @click="copyLink"
            >
                <IconCheck v-if="copied" />
                {{ copied ? 'Đã chép đường dẫn' : 'Chép đường dẫn tải' }}
            </button>

            <p class="mt-3 text-xs leading-normal text-ink-3">
                Mở file trên máy Android để cài đè lên bản đang dùng, dữ liệu
                trên máy vẫn giữ. Gửi đường dẫn cho vựa thì vựa tự tải bản mới
                nhất, không cần gửi file.
            </p>
        </div>
    </div>
</template>
