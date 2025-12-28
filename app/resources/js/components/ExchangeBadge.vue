<script setup lang="ts">
import { Badge } from '@/components/ui/badge';

interface Props {
  exchange: 'ASX' | 'NZX' | 'NASDAQ' | 'NYSE' | 'CRYPTO' | string;
  size?: 'sm' | 'md';
}

const props = withDefaults(defineProps<Props>(), {
  size: 'sm'
});

// Exchange badge color configuration
const exchangeStyles = {
  ASX: {
    variant: 'default' as const,
    bgClass: 'bg-yellow-100 dark:bg-yellow-900',
    textClass: 'text-yellow-800 dark:text-yellow-200'
  },
  NZX: {
    variant: 'secondary' as const,
    bgClass: 'bg-green-100 dark:bg-green-900',
    textClass: 'text-green-800 dark:text-green-200'
  },
  NASDAQ: {
    variant: 'outline' as const,
    bgClass: 'bg-blue-100 dark:bg-blue-900',
    textClass: 'text-blue-800 dark:text-blue-200'
  },
  NYSE: {
    variant: 'secondary' as const,
    bgClass: 'bg-purple-100 dark:bg-purple-900',
    textClass: 'text-purple-800 dark:text-purple-200'
  },
  CRYPTO: {
    variant: 'secondary' as const,
    bgClass: 'bg-rose-100 dark:bg-rose-900',
    textClass: 'text-rose-800 dark:text-rose-200'
  }
};

// Get exchange badge style configuration
const getExchangeStyle = (exchange: string) => {
  return exchangeStyles[exchange as keyof typeof exchangeStyles] || exchangeStyles.ASX;
};

const style = getExchangeStyle(props.exchange);
const sizeClass = props.size === 'md' ? 'text-sm' : 'text-xs';
</script>

<template>
  <Badge 
    :variant="style.variant" 
    :class="[sizeClass, style.bgClass, style.textClass]"
  >
    {{ exchange }}
  </Badge>
</template>