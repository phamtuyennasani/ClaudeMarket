<script setup lang="ts">
// Bỏ qua mood để avatar của các tin nhắn đã trả lời đứng yên.
defineProps<{
    avatar?: boolean;
    mood?: 'idle' | 'wink' | 'listening' | 'thinking' | 'happy';
}>();
</script>

<template>
    <svg
        viewBox="0 0 48 48"
        aria-hidden="true"
        class="mam size-10 shrink-0"
        :class="{ 'mam-avatar rounded-full p-1': avatar }"
        :data-mood="mood"
    >
        <g class="sprout">
            <path
                class="leaf left"
                d="M24 16C22 7 15 5 9 7c2 7 7 11 15 9Z"
                fill="#91e6a7"
            />
            <path
                class="leaf right"
                d="M24 16C25 6 33 1 40 3c-1 9-8 14-16 13Z"
                fill="#d2f6a7"
            />
            <path
                d="M7 29c0-9 7-14 17-14s18 5 18 14c0 8-7 14-18 14-4 0-6-.4-8-1.4l-8.4 2.6 2-7A13 13 0 0 1 7 29Z"
                fill="white"
            />
            <g class="expression" fill="#116644">
                <g v-if="mood === 'happy' || mood === 'wink'" fill="#ffa594">
                    <ellipse cx="13.7" cy="32" rx="2.8" ry="1.5" />
                    <ellipse cx="34.3" cy="32" rx="2.8" ry="1.5" />
                </g>
                <g fill="none" stroke="#116644" stroke-linecap="round">
                    <g class="eyes" stroke-width="3.4">
                        <path v-if="mood !== 'happy'" d="M17 26v3" />
                        <path
                            v-if="mood !== 'happy' && mood !== 'wink'"
                            d="M31 26v3"
                        />
                    </g>
                    <path
                        v-if="mood === 'happy'"
                        d="M14 28q3-5 6 0m8 0q3-5 6 0"
                        stroke-width="2.5"
                    />
                    <path
                        v-if="mood === 'wink'"
                        d="M33.7 25.5 29 28l4.7 1.6"
                        stroke-width="2.4"
                        stroke-linejoin="round"
                    />
                    <path
                        v-if="mood !== 'thinking' && mood !== 'happy'"
                        d="M20 33c2.8 2.6 5.2 2.6 8 0"
                        stroke-width="2.2"
                    />
                </g>
                <g v-if="mood === 'happy'">
                    <path d="M19 32q5 1 10 0c-.8 7.8-9.2 7.8-10 0Z" />
                    <path d="M21 36q3-3 6 0-3 3-6 0Z" fill="#ff9988" />
                </g>
                <ellipse
                    v-if="mood === 'thinking'"
                    cx="24"
                    cy="34"
                    rx="2.3"
                    ry="2.1"
                />
            </g>
        </g>
        <g v-if="mood === 'happy' || mood === 'wink'" fill="#ffed9e">
            <path
                class="spark"
                d="M43 7q.6 5.3 5 6-4.4.7-5 6-.6-5.3-5-6 4.4-.7 5-6Z"
            />
            <path
                class="spark"
                d="M4 16q.5 3.6 3.8 4.3Q4.5 21 4 25q-.5-4-3.8-4.7Q3.5 19.6 4 16Z"
            />
        </g>
    </svg>
</template>

<style scoped>
.mam {
    pointer-events: none;
}
.mam[data-mood] {
    overflow: visible;
}
.sprout {
    transform-origin: 24px 30px;
}
.leaf {
    transform-origin: 24px 16px;
}
.eyes {
    transform-origin: 24px 27.5px;
}
.spark {
    transform-box: fill-box;
    transform-origin: center;
}

@media (prefers-reduced-motion: no-preference) {
    .expression {
        transition: transform 260ms ease-out;
    }
    [data-mood='idle'] .sprout {
        animation: breathe 4.2s ease-in-out infinite;
    }
    :is([data-mood='idle'], [data-mood='listening'], [data-mood='thinking'])
        .eyes {
        animation: blink 7.4s linear infinite;
    }
    [data-mood='idle'] .expression {
        animation: glance 8.4s ease-in-out infinite;
    }
    [data-mood='listening'] .sprout {
        animation: listen 3.6s ease-in-out infinite;
    }
    [data-mood='listening'] .expression {
        transform: translate(2px, 2px);
    }
    [data-mood] .leaf {
        animation: sway 4.2s ease-in-out infinite;
    }
    .left {
        --swing: 13deg;
    }
    .right {
        --swing: -11deg;
    }
    [data-mood] .right {
        animation-delay: -0.32s;
    }
    [data-mood='thinking'] .expression {
        animation: look-up 2.4s ease-in-out infinite;
    }
    [data-mood='thinking'] .sprout {
        animation: ponder 2.4s ease-in-out infinite;
    }
    [data-mood='thinking'] .leaf {
        animation-duration: 0.95s;
    }
    :is([data-mood='wink'], [data-mood='happy']) .sprout {
        animation: hop 0.92s cubic-bezier(0.34, 0, 0.3, 1);
    }
    :is([data-mood='wink'], [data-mood='happy']) .leaf {
        animation-duration: 0.56s;
    }
    .spark {
        animation: sparkle 0.72s 0.12s ease-out both;
    }
    .spark + .spark {
        animation-delay: 0.32s;
    }
}

@keyframes breathe {
    50% {
        transform: translateY(-1.8px) rotate(-3deg);
    }
}
@keyframes sway {
    48% {
        transform: rotate(var(--swing));
    }
}
@keyframes blink {
    0%,
    22%,
    25%,
    76%,
    79%,
    82%,
    85%,
    100% {
        transform: none;
    }
    23.5%,
    77.5%,
    83.5% {
        transform: scaleY(0.18);
    }
}
@keyframes glance {
    0%,
    42%,
    57%,
    100% {
        transform: none;
    }
    46%,
    53% {
        transform: translate(-2.4px, -1.2px);
    }
}
@keyframes listen {
    14%,
    45% {
        transform: translateX(1px) rotate(9deg);
    }
    55% {
        transform: translate(1px, 2px) rotate(6deg);
    }
    65% {
        transform: translateX(1px) rotate(8deg);
    }
}
@keyframes look-up {
    18%,
    46% {
        transform: translate(2.5px, -2px);
    }
    62%,
    82% {
        transform: translate(-2.5px, -2px);
    }
}
@keyframes ponder {
    26%,
    46% {
        transform: rotate(9deg) translateY(-1px);
    }
    75% {
        transform: rotate(-7deg);
    }
}
@keyframes hop {
    12% {
        transform: translateY(2px) scale(1.04, 0.93);
    }
    38% {
        transform: translateY(-4px) rotate(-10deg) scale(1.04);
    }
    60% {
        transform: translateY(1px) rotate(4deg) scale(1.02, 0.97);
    }
    78% {
        transform: translateY(-1px) rotate(-2deg);
    }
}
@keyframes sparkle {
    0% {
        opacity: 0;
        transform: translateY(4px) rotate(-32deg) scale(0.2);
    }
    36% {
        opacity: 1;
        transform: scale(1.12);
    }
    100% {
        opacity: 0;
        transform: translateY(-6px) rotate(32deg) scale(0.35);
    }
}
</style>
