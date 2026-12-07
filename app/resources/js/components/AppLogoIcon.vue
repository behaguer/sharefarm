<script setup lang="ts">
import type { HTMLAttributes } from 'vue';
import lightLogo from '../../img/share-farm-circle-icon-light.svg';
import darkLogo from '../../img/share-farm-circle-icon-dark.svg';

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
            :src="lightLogo"
            alt="ShareFarm"
            class="h-full w-full object-contain dark:hidden"
        />
        <img
            :src="darkLogo"
            alt="ShareFarm"
            class="hidden h-full w-full object-contain dark:block"
        />
    </div>
</template>
