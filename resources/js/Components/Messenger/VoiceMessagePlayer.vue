<script setup>
import { onUnmounted, ref } from 'vue';

defineProps({
    src: {
        type: String,
        required: true,
    },
    outbound: {
        type: Boolean,
        default: false,
    },
    avatarUrl: {
        type: String,
        default: '',
    },
    avatarLabel: {
        type: String,
        default: '',
    },
    avatarClass: {
        type: String,
        default: 'bg-[#8696a0]',
    },
});

const audioEl = ref(null);
const playing = ref(false);
const currentTime = ref(0);
const duration = ref(0);
let pressedAt = 0;

const waveformHeights = [5, 8, 12, 7, 14, 9, 16, 6, 13, 8, 11, 7, 15, 9, 12, 6, 14, 8, 10, 6, 13, 9, 7, 11, 6, 12, 8];

function formatTime(value) {
    if (!Number.isFinite(value) || value < 0) {
        return '0:00';
    }

    const total = Math.floor(value);
    const minutes = Math.floor(total / 60);
    const seconds = total % 60;

    return `${minutes}:${String(seconds).padStart(2, '0')}`;
}

function onPlayClick(event) {
    event.stopPropagation();
    if (Date.now() - pressedAt > 450) {
        return;
    }

    togglePlayback();
}

function togglePlayback() {
    const audio = audioEl.value;

    if (!audio) {
        return;
    }

    if (playing.value) {
        audio.pause();

        return;
    }

    Promise.resolve(audio.play()).catch(() => {
        playing.value = false;
    });
}

function onTimeUpdate() {
    currentTime.value = audioEl.value?.currentTime ?? 0;
}

function onLoadedMetadata() {
    duration.value = audioEl.value?.duration ?? 0;
}

function onPlay() {
    playing.value = true;
}

function onPause() {
    playing.value = false;
}

function onEnded() {
    playing.value = false;
    currentTime.value = 0;

    if (audioEl.value) {
        audioEl.value.currentTime = 0;
    }
}

function progressRatio() {
    if (!duration.value) {
        return 0;
    }

    return Math.min(1, currentTime.value / duration.value);
}

function seek(event) {
    event.stopPropagation();
    const audio = audioEl.value;
    if (!audio || !duration.value) {
        return;
    }

    const rect = event.currentTarget.getBoundingClientRect();
    const ratio = Math.min(1, Math.max(0, (event.clientX - rect.left) / rect.width));
    audio.currentTime = ratio * duration.value;
    currentTime.value = audio.currentTime;
}

onUnmounted(() => {
    audioEl.value?.pause();
});
</script>

<template>
    <div
        data-voice-player
        class="flex w-[min(100%,17.5rem)] items-center gap-2 sm:w-[min(100%,20rem)]"
        @click.stop
    >
        <div
            v-if="outbound"
            class="relative h-11 w-11 shrink-0"
        >
            <img
                v-if="avatarUrl"
                :src="avatarUrl"
                alt=""
                class="h-11 w-11 rounded-full object-cover"
            />
            <span
                v-else
                class="flex h-11 w-11 items-center justify-center rounded-full text-sm font-semibold text-white"
                :class="avatarClass"
            >
                {{ avatarLabel || '?' }}
            </span>
            <span class="absolute -bottom-0.5 -right-0.5 flex h-4 w-4 items-center justify-center rounded-full bg-[#53bdeb] text-white ring-2 ring-[#d9fdd3]">
                <svg class="h-2.5 w-2.5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                    <path d="M12 14a3 3 0 003-3V6a3 3 0 10-6 0v5a3 3 0 003 3zm5-3a5 5 0 01-10 0H5a7 7 0 0014 0h-2zM11 19.93V22h2v-2.07A8 8 0 0020 12h-2a6 6 0 01-12 0H4a8 8 0 007 7.93z" />
                </svg>
            </span>
        </div>

        <button
            type="button"
            class="flex h-8 w-6 shrink-0 items-center justify-center text-[#111b21]"
            :aria-label="playing ? 'Pause' : 'Play'"
            @pointerdown="pressedAt = Date.now()"
            @click="onPlayClick"
        >
            <svg
                v-if="!playing"
                class="ml-0.5 h-5 w-5"
                viewBox="0 0 24 24"
                fill="currentColor"
            >
                <path d="M8 5v14l11-7z" />
            </svg>
            <svg
                v-else
                class="h-5 w-5"
                viewBox="0 0 24 24"
                fill="currentColor"
            >
                <path d="M6 5h4v14H6V5zm8 0h4v14h-4V5z" />
            </svg>
        </button>

        <div class="min-w-0 flex-1">
            <button
                type="button"
                class="relative flex h-7 w-full items-center"
                @click="seek"
            >
                <span class="flex h-5 w-full items-center gap-[2px]">
                    <span
                        v-for="(height, index) in waveformHeights"
                        :key="index"
                        class="w-[2.5px] rounded-full"
                        :class="index / waveformHeights.length <= progressRatio() ? 'bg-[#667781]' : 'bg-[#c5cdd4]'"
                        :style="{ height: `${height}px` }"
                    />
                </span>
                <span
                    class="absolute top-1/2 h-3 w-3 -translate-y-1/2 rounded-full bg-[#53bdeb] shadow-sm"
                    :style="{ left: `calc(${progressRatio() * 100}% - 6px)` }"
                />
            </button>
            <p class="text-[12px] leading-none text-[#667781]">
                {{ formatTime(playing || currentTime > 0 ? currentTime : duration) }}
            </p>
        </div>

        <div
            v-if="!outbound"
            class="relative h-11 w-11 shrink-0"
        >
            <img
                v-if="avatarUrl"
                :src="avatarUrl"
                alt=""
                class="h-11 w-11 rounded-full object-cover"
            />
            <span
                v-else
                class="flex h-11 w-11 items-center justify-center rounded-full text-sm font-semibold text-white"
                :class="avatarClass"
            >
                {{ avatarLabel || '?' }}
            </span>
            <span class="absolute -bottom-0.5 -right-0.5 flex h-4 w-4 items-center justify-center rounded-full bg-[#53bdeb] text-white ring-2 ring-white">
                <svg class="h-2.5 w-2.5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                    <path d="M12 14a3 3 0 003-3V6a3 3 0 10-6 0v5a3 3 0 003 3zm5-3a5 5 0 01-10 0H5a7 7 0 0014 0h-2zM11 19.93V22h2v-2.07A8 8 0 0020 12h-2a6 6 0 01-12 0H4a8 8 0 007 7.93z" />
                </svg>
            </span>
        </div>

        <audio
            ref="audioEl"
            :src="src"
            preload="metadata"
            class="hidden"
            @timeupdate="onTimeUpdate"
            @loadedmetadata="onLoadedMetadata"
            @play="onPlay"
            @pause="onPause"
            @ended="onEnded"
        />
    </div>
</template>
