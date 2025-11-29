<script setup lang="ts">
import { onMounted, computed } from 'vue'
import { router } from '@inertiajs/vue3'
import AppLayout from '@/layouts/AppLayout.vue'
import { Button } from '@/components/ui/button'
import { useStockPicksStore, type StockPick } from '@/stores/stockPicks'
import { dashboard, stockPicks as stockPicksRoute } from '@/routes'
import { type BreadcrumbItem } from '@/types'
import { Head } from '@inertiajs/vue3'
import { TrendingUp, DollarSign, ShoppingCart, Globe } from 'lucide-vue-next'

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Dashboard',
        href: dashboard().url,
    },
]

const stockPicksStore = useStockPicksStore()

// Exchange rates (matches the backend logic)
const exchangeRates = {
  'USD': 1.0,
  'AUD': 1 / 1.55, // 1 AUD = ~0.645 USD 
  'NZD': 1 / 1.75, // 1 NZD = ~0.571 USD
}

// Currency conversion function
function convertToUSD(amount: number, fromCurrency: string): number {
  return amount * (exchangeRates[fromCurrency as keyof typeof exchangeRates] || 1.0)
}

// Currency rates for display
const currencyRates = computed(() => [
  { 
    currency: 'USD', 
    code: 'USD',
    rate: 1.0, 
    symbol: '$',
    flag: '🇺🇸',
    description: 'US Dollar (Base)'
  },
  { 
    currency: 'AUD', 
    code: 'AUD',
    rate: 1.55, 
    symbol: 'A$',
    flag: '🇦🇺',
    description: '1 USD = 1.55 AUD'
  },
  { 
    currency: 'NZD', 
    code: 'NZD',
    rate: 1.75, 
    symbol: 'NZ$',
    flag: '🇳🇿',
    description: '1 USD = 1.75 NZD'
  }
])

// Only show purchased stocks (completed buy orders)
const purchasedStocks = computed(() => {
  return stockPicksStore.stockPicks.filter(pick => pick.buy_order_complete && pick.stocks_purchased && pick.stocks_purchased > 0)
})

const hasPurchasedStocks = computed(() => {
  return purchasedStocks.value.length > 0
})

const totalValue = computed(() => {
  return purchasedStocks.value.reduce((sum, pick) => {
    const price = pick.current_price || pick.price || 0
    const shares = pick.stocks_purchased || 0
    const valueInLocalCurrency = price * shares
    const valueInUSD = convertToUSD(valueInLocalCurrency, pick.currency || 'USD')
    return sum + valueInUSD
  }, 0)
})

const totalShares = computed(() => {
  return purchasedStocks.value.reduce((sum, pick) => {
    return sum + (pick.stocks_purchased || 0)
  }, 0)
})

const purchasedCount = computed(() => {
  return purchasedStocks.value.length
})

function goToStockPicks() {
  router.visit(stockPicksRoute().url)
}

onMounted(() => {
  stockPicksStore.fetchStockPicks()
})
</script>

<template>
    <Head title="Dashboard" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <!-- Loading State -->
        <div v-if="stockPicksStore.loading" class="flex h-full flex-1 items-center justify-center">
            <div class="text-center">
                <div class="animate-spin rounded-full h-8 w-8 border-b-2 border-gray-900 dark:border-gray-100 mx-auto mb-4"></div>
                <p class="text-gray-600 dark:text-gray-400">Loading your portfolio...</p>
            </div>
        </div>

        <!-- Error State -->
        <div v-else-if="stockPicksStore.error" class="flex h-full flex-1 items-center justify-center">
            <div class="text-center">
                <p class="text-red-600 dark:text-red-400 mb-4">{{ stockPicksStore.error }}</p>
                <Button @click="stockPicksStore.fetchStockPicks()" variant="outline">
                    Try Again
                </Button>
            </div>
        </div>

        <!-- No Purchased Stocks - Overlay Message -->
        <div v-else-if="!hasPurchasedStocks" class="relative flex h-full flex-1 items-center justify-center">
            <!-- Background overlay -->
            <div class="absolute inset-0 bg-gray-50 dark:bg-gray-900/50 rounded-xl border border-sidebar-border/70 dark:border-sidebar-border"></div>
            
            <!-- Centered message -->
            <div class="relative z-10 text-center max-w-md mx-auto p-8">
                <div class="mb-6">
                    <TrendingUp class="h-16 w-16 text-gray-400 dark:text-gray-600 mx-auto mb-4" />
                </div>
                <h2 class="text-2xl font-semibold text-gray-900 dark:text-gray-100 mb-4">
                    No Stock Purchases Yet
                </h2>
                <p class="text-gray-600 dark:text-gray-400 mb-6">
                    You haven't purchased any stocks yet. Start by selecting your stocks and then use the distribution page to complete your purchases.
                </p>
                <Button @click="goToStockPicks()" size="lg" class="inline-flex items-center gap-2">
                    <ShoppingCart class="h-4 w-4" />
                    Start Portfolio
                </Button>
            </div>
        </div>

        <!-- Stock Picks Dashboard -->
        <div v-else class="flex h-full flex-1 flex-col gap-4 overflow-x-auto rounded-xl p-4">
            <!-- Summary Cards -->
            <div class="grid auto-rows-min gap-4 md:grid-cols-2 lg:grid-cols-4">
                <!-- Total Portfolio Value -->
                <div class="relative overflow-hidden rounded-xl border border-sidebar-border/70 dark:border-sidebar-border bg-white dark:bg-gray-800 p-6">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm font-medium text-gray-600 dark:text-gray-400">Portfolio Value</p>
                            <p class="text-2xl font-bold text-gray-900 dark:text-gray-100">
                                ${{ totalValue.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) }}
                            </p>
                        </div>
                        <DollarSign class="h-8 w-8 text-green-600" />
                    </div>
                </div>

                <!-- Total Shares -->
                <div class="relative overflow-hidden rounded-xl border border-sidebar-border/70 dark:border-sidebar-border bg-white dark:bg-gray-800 p-6">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm font-medium text-gray-600 dark:text-gray-400">Total Shares</p>
                            <p class="text-2xl font-bold text-gray-900 dark:text-gray-100">
                                {{ totalShares.toLocaleString() }}
                            </p>
                        </div>
                        <TrendingUp class="h-8 w-8 text-blue-600" />
                    </div>
                </div>

                <!-- Purchased Stocks -->
                <div class="relative overflow-hidden rounded-xl border border-sidebar-border/70 dark:border-sidebar-border bg-white dark:bg-gray-800 p-6">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm font-medium text-gray-600 dark:text-gray-400">Stocks Owned</p>
                            <p class="text-2xl font-bold text-gray-900 dark:text-gray-100">
                                {{ purchasedCount }}
                            </p>
                        </div>
                        <ShoppingCart class="h-8 w-8 text-purple-600" />
                    </div>
                </div>

                <!-- Currency Rates -->
                <div class="relative overflow-hidden rounded-xl border border-sidebar-border/70 dark:border-sidebar-border bg-white dark:bg-gray-800 p-6">
                    <div class="flex items-center justify-between mb-4">
                        <div>
                            <p class="text-sm font-medium text-gray-600 dark:text-gray-400">Exchange Rates</p>
                            <p class="text-xs text-gray-500 dark:text-gray-500 mt-1">USD Base</p>
                        </div>
                        <Globe class="h-8 w-8 text-indigo-600" />
                    </div>
                    <div class="space-y-2">
                        <div 
                            v-for="rate in currencyRates" 
                            :key="rate.code"
                            class="flex items-center justify-between"
                        >
                            <div class="flex items-center gap-2">
                                <span class="text-sm">{{ rate.flag }}</span>
                                <span class="text-sm font-medium text-gray-900 dark:text-gray-100">{{ rate.code }}</span>
                            </div>
                            <span v-if="rate.code === 'USD'" class="text-sm text-gray-600 dark:text-gray-400">
                                Base
                            </span>
                            <span v-else class="text-sm text-gray-600 dark:text-gray-400">
                                {{ rate.rate.toFixed(2) }}
                            </span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Purchased Stocks List -->
            <div class="relative min-h-[50vh] flex-1 rounded-xl border border-sidebar-border/70 dark:border-sidebar-border bg-white dark:bg-gray-800">
                <div class="p-6">
                    <div class="mb-6">
                        <h3 class="text-lg font-semibold text-gray-900 dark:text-gray-100">Your Portfolio</h3>
                    </div>

                    <div class="space-y-4">
                        <div 
                            v-for="pick in purchasedStocks" 
                            :key="pick.id"
                            class="flex items-center justify-between p-4 rounded-lg border border-gray-200 dark:border-gray-700"
                        >
                            <div class="flex items-center space-x-4">
                                <div>
                                    <div class="flex items-center gap-2">
                                        <h4 class="font-medium text-gray-900 dark:text-gray-100">{{ pick.ticker }}</h4>
                                        <span class="inline-flex items-center px-2 py-1 rounded-full text-xs font-medium bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-200">
                                            ✓ Owned
                                        </span>
                                    </div>
                                    <p class="text-sm text-gray-500 dark:text-gray-400">{{ pick.name }}</p>
                                    <p class="text-sm text-gray-600 dark:text-gray-300">
                                        ${{ (pick.current_price || pick.price || 0).toFixed(2) }} {{ pick.currency }}
                                    </p>
                                </div>
                            </div>
                            
                            <div class="text-right">
                                <p class="text-sm font-medium text-gray-900 dark:text-gray-100">
                                    {{ pick.stocks_purchased }} shares
                                </p>
                                <p class="text-sm text-gray-500 dark:text-gray-400">
                                    ${{ convertToUSD((pick.current_price || pick.price || 0) * pick.stocks_purchased, pick.currency || 'USD').toFixed(2) }} USD
                                </p>
                                <p class="text-xs text-gray-400 dark:text-gray-500">
                                    ${{ ((pick.current_price || pick.price || 0) * pick.stocks_purchased).toFixed(2) }} {{ pick.currency }}
                                </p>
                                <p v-if="pick.purchase_date" class="text-xs text-gray-400 dark:text-gray-500">
                                    Purchased {{ new Date(pick.purchase_date).toLocaleDateString() }}
                                </p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
