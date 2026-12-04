<script setup lang="ts">
import type { HTMLAttributes } from 'vue';

defineOptions({
    inheritAttrs: false,
});

interface Props {
    className?: HTMLAttributes['class'];
}

defineProps<Props>();
</script>

<template>
    <div class="display-block" :class="className">
        <img
            src="/img/hook-cropped.svg"
            alt="Welcome to ShareFarm"
            class="flex-1 dark:bg-[#161615] dark:text-[#EDEDEC] h-full w-full object-center"
        />
    </div>
</template>
