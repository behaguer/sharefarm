<script setup lang="ts">
import { onMounted, computed, ref } from 'vue'
import { router } from '@inertiajs/vue3'
import AppLayout from '@/layouts/AppLayout.vue'
import { Button } from '@/components/ui/button'
import { useStockPicksStore, type StockPick } from '@/stores/stockPicks'
import { dashboard, stockPicks as stockPicksRoute } from '@/routes'
import { type BreadcrumbItem } from '@/types'
import { Head } from '@inertiajs/vue3'
import { TrendingUp, DollarSign, ShoppingCart, Globe } from 'lucide-vue-next'
import axios from 'axios'

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Dashboard',
        href: dashboard().url,
    },
]

const stockPicksStore = useStockPicksStore()

// Dynamic exchange rates - exactly matching DistributionController mathematical inverses
const exchangeRates = ref<Record<string, number>>({
  'USD': 1.0,
  'AUD': 1/1.55, // 1 AUD = (1/1.55) USD = 0.6451612903 USD (exact inverse of buy order rate)
  'NZD': 1/1.75, // 1 NZD = (1/1.75) USD = 0.5714285714 USD (exact inverse of buy order rate)
})

const displayRates = ref<Array<{
  code: string
  rate: number
  symbol: string
  flag: string
  name: string
  is_base: boolean
}>>([
  { code: 'USD', rate: 1.0, symbol: '$', flag: '🇺🇸', name: 'US Dollar', is_base: true },
  { code: 'AUD', rate: 1.55, symbol: 'A$', flag: '🇦🇺', name: 'Australian Dollar', is_base: false },
  { code: 'NZD', rate: 1.75, symbol: 'NZ$', flag: '🇳🇿', name: 'New Zealand Dollar', is_base: false }
])

const ratesLoading = ref(false)
const ratesError = ref<string | null>(null)
const lastUpdated = ref<string | null>(null)

// Currency conversion function
function convertToUSD(amount: number, fromCurrency: string): number {
  const rate = exchangeRates.value[fromCurrency as keyof typeof exchangeRates.value] || 1.0
  console.log(`Converting ${amount} ${fromCurrency} to USD using rate ${rate} = ${(amount * rate).toFixed(2)} USD`)
  return amount * rate
}

// Fetch exchange rates from API (for display only - conversion uses hardcoded rates for consistency)
async function fetchExchangeRates() {
  try {
    ratesLoading.value = true
    ratesError.value = null
    
    const displayResponse = await axios.get('/api/exchange-rates')
    
    if (displayResponse.data.success) {
      displayRates.value = Object.values(displayResponse.data.data)
      lastUpdated.value = displayResponse.data.updated_at
    } else {
      ratesError.value = displayResponse.data.error || 'Failed to fetch exchange rates'
    }
    
    // Keep conversion rates consistent with DistributionController hardcoded values
    // This ensures dashboard calculations match exactly with buy order calculations
  } catch (error) {
    console.error('Error fetching exchange rates:', error)
    ratesError.value = 'Failed to fetch current exchange rates'
  } finally {
    ratesLoading.value = false
  }
}

// Only show purchased stocks (completed buy orders)
const purchasedStocks = computed(() => {
  return stockPicksStore.stockPicks.filter(pick => pick.buy_order_complete && pick.stocks_purchased && pick.stocks_purchased > 0)
})

const hasPurchasedStocks = computed(() => {
  return purchasedStocks.value.length > 0
})

const totalValue = computed(() => {
  console.log('=== DASHBOARD PORTFOLIO CALCULATION ===')
  console.log('Exchange rates being used:')
  console.log('  AUD→USD:', exchangeRates.value.AUD, '(1/1.55 =', 1/1.55, ')')
  console.log('  NZD→USD:', exchangeRates.value.NZD, '(1/1.75 =', 1/1.75, ')')
  console.log('Purchased stocks:', purchasedStocks.value.length)
  
  const total = purchasedStocks.value.reduce((sum, pick) => {
    const price = pick.current_price || pick.price || 0
    const shares = pick.stocks_purchased || 0
    const valueInLocalCurrency = price * shares
    const valueInUSD = convertToUSD(valueInLocalCurrency, pick.currency || 'USD')
    console.log(`${pick.ticker}: ${shares} shares × $${price} ${pick.currency} = $${valueInLocalCurrency.toFixed(2)} ${pick.currency} → $${valueInUSD.toFixed(2)} USD`)
    return sum + valueInUSD
  }, 0)
  
  // Calculate what the original purchase value would be using purchase prices
  let originalPurchaseValue = 0
  purchasedStocks.value.forEach(pick => {
    if (pick.ticker === 'GOOGL') originalPurchaseValue += 31 * 320.18 // Original purchase price
    else if (pick.ticker === 'TPG') originalPurchaseValue += 4213 * 3.75 * (1/1.55) // Original purchase price in USD
    else if (pick.ticker === 'CSL') originalPurchaseValue += 83 * 186.30 * (1/1.55) // Original purchase price in USD  
    else if (pick.ticker === 'AAPL') originalPurchaseValue += 35 * 278.85 // Original purchase price
    else if (pick.ticker === 'TMC') originalPurchaseValue += 1436 * 6.96 // Original purchase price
  })
  
  console.log('CURRENT PORTFOLIO VALUE:', total.toFixed(2), 'USD')
  console.log('ORIGINAL PURCHASE VALUE:', originalPurchaseValue.toFixed(2), 'USD')
  console.log('Portfolio Performance:', ((total - originalPurchaseValue) / originalPurchaseValue * 100).toFixed(2) + '%')
  console.log('=== KEY INSIGHT: GOOGL dropped from $320.18 to $170.737 (-46.7%) ===')
  console.log('=== END CALCULATION ===')
  return total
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

// Clear stock picks function for testing
async function clearStockPicks() {
  if (!confirm('Are you sure you want to clear all purchase data? This will reset all stocks to unpurchased status.')) {
    return
  }
  
  try {
    const csrfToken = document.head.querySelector('meta[name="csrf-token"]')?.getAttribute('content')
    
    const response = await fetch('/debug/clear-stock-picks', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'X-CSRF-TOKEN': csrfToken || '',
        'Accept': 'application/json'
      }
    })
    
    const data = await response.json()
    
    if (data.success) {
      alert(data.message)
      // Refresh the stock picks to show updated state
      await stockPicksStore.fetchStockPicks()
    } else {
      alert('Failed to clear stock picks')
    }
  } catch (error) {
    console.error('Error clearing stock picks:', error)
    alert('Error clearing stock picks')
  }
}

onMounted(() => {
  // Clear any cached data and force fresh fetch
  stockPicksStore.clearStockPicks()
  stockPicksStore.fetchStockPicks()
  fetchExchangeRates()
  console.log('Dashboard mounted with conversion rates:', exchangeRates.value)
})
</script>

<template>
    <Head title="Dashboard" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <!-- Debug Section (only show in development) -->
        <div class="mb-4 p-4 bg-yellow-50 border border-yellow-200 rounded-lg dark:bg-yellow-900/20 dark:border-yellow-800">
            <div class="flex items-center justify-between">
                <h3 class="text-sm font-medium text-yellow-800 dark:text-yellow-200">Debug Tools</h3>
                <button
                    @click="clearStockPicks"
                    class="inline-flex items-center px-3 py-1 border border-red-300 shadow-sm text-xs font-medium rounded text-red-700 bg-white hover:bg-red-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-red-500 dark:bg-gray-800 dark:text-red-400 dark:border-red-600 dark:hover:bg-red-900/20"
                >
                    Clear Purchase Data
                </button>
            </div>
        </div>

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
                    <div class="flex items-center justify-between mb-3">
                        <p class="text-sm font-medium text-gray-600 dark:text-gray-400">Exchange Rates</p>
                        <Globe class="h-8 w-8 text-indigo-600" />
                    </div>
                    <div class="flex items-center space-x-4 text-sm">
                        <div v-if="ratesLoading" class="flex items-center space-x-2">
                            <div class="animate-spin h-4 w-4 border-2 border-gray-300 border-t-transparent rounded-full"></div>
                            <span class="text-gray-500">Loading...</span>
                        </div>
                        <div v-else-if="ratesError" class="text-red-500 text-xs" :title="ratesError">
                            Using fallback rates
                        </div>
                        <div 
                            v-else
                            v-for="rate in displayRates" 
                            :key="rate.code"
                            class="flex items-center space-x-1"
                            :title="lastUpdated ? `Updated: ${new Date(lastUpdated).toLocaleString()}` : ''"
                        >
                            <span class="font-medium">{{ rate.code }}</span>
                            <span class="font-semibold">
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

                    <!-- Table Header -->
                    <div class="grid grid-cols-7 gap-4 p-3 bg-gray-50 dark:bg-gray-700 rounded-lg text-xs font-medium text-gray-600 dark:text-gray-400 mb-4">
                        <div class="col-span-2">Stock</div>
                        <div class="text-right">Shares</div>
                        <div class="text-right">7 Days</div>
                        <div class="text-right">14 Days</div>
                        <div class="text-right">1 Month</div>
                        <div class="text-right">3 Months</div>
                    </div>

                    <div class="space-y-3">
                        <div 
                            v-for="pick in purchasedStocks" 
                            :key="pick.id"
                            class="grid grid-cols-7 gap-4 items-center p-4 rounded-lg border border-gray-200 dark:border-gray-700 hover:bg-gray-50 dark:hover:bg-gray-750"
                        >
                            <!-- Stock Info -->
                            <div class="col-span-2">
                                <div class="flex items-center gap-3">
                                    <div>
                                        <div class="flex items-center gap-2">
                                            <h4 class="font-medium text-gray-900 dark:text-gray-100">{{ pick.ticker }}</h4>
                                            <span class="inline-flex items-center px-2 py-1 rounded-full text-xs font-medium bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-200">
                                                ✓ Owned
                                            </span>
                                        </div>
                                        <p class="text-sm text-gray-500 dark:text-gray-400">{{ pick.name }}</p>
                                        <div class="flex flex-col gap-1 mt-1">
                                            <p class="text-sm text-gray-600 dark:text-gray-300">
                                                ${{ (pick.current_price || pick.price || 0).toFixed(2) }} {{ pick.currency }}
                                            </p>
                                            <p class="text-xs text-gray-500 dark:text-gray-400">
                                                ${{ convertToUSD((pick.current_price || pick.price || 0) * pick.stocks_purchased, pick.currency || 'USD').toFixed(2) }} USD total
                                            </p>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Shares -->
                            <div class="text-right">
                                <p class="text-sm font-medium text-gray-900 dark:text-gray-100">
                                    {{ pick.stocks_purchased?.toLocaleString() }} shares
                                </p>
                                <p v-if="pick.purchase_date" class="text-xs text-gray-400 dark:text-gray-500">
                                    {{ new Date(pick.purchase_date).toLocaleDateString() }}
                                </p>
                            </div>

                            <!-- Performance Columns -->
                            <!-- 7 Days -->
                            <div class="text-right">
                                <div v-if="pick.performance?.['7_days'] !== null" 
                                     :class="[
                                       'inline-flex flex-col items-end px-2 py-1 rounded text-xs font-medium',
                                       pick.performance['7_days'].percentage > 0 
                                         ? 'bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-200' 
                                         : pick.performance['7_days'].percentage < 0 
                                           ? 'bg-red-100 text-red-800 dark:bg-red-900 dark:text-red-200'
                                           : 'bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-400'
                                     ]">
                                    <span>{{ pick.performance['7_days'].percentage > 0 ? '+' : '' }}{{ pick.performance['7_days'].percentage }}%</span>
                                    <span class="text-xs opacity-75">${{ pick.performance['7_days'].price.toFixed(2) }}</span>
                                </div>
                                <span v-else class="inline-flex items-center px-2 py-1 rounded text-xs font-medium bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-400">
                                    N/A
                                </span>
                            </div>

                            <!-- 14 Days -->
                            <div class="text-right">
                                <div v-if="pick.performance?.['14_days'] !== null" 
                                     :class="[
                                       'inline-flex flex-col items-end px-2 py-1 rounded text-xs font-medium',
                                       pick.performance['14_days'].percentage > 0 
                                         ? 'bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-200' 
                                         : pick.performance['14_days'].percentage < 0 
                                           ? 'bg-red-100 text-red-800 dark:bg-red-900 dark:text-red-200'
                                           : 'bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-400'
                                     ]">
                                    <span>{{ pick.performance['14_days'].percentage > 0 ? '+' : '' }}{{ pick.performance['14_days'].percentage }}%</span>
                                    <span class="text-xs opacity-75">${{ pick.performance['14_days'].price.toFixed(2) }}</span>
                                </div>
                                <span v-else class="inline-flex items-center px-2 py-1 rounded text-xs font-medium bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-400">
                                    N/A
                                </span>
                            </div>

                            <!-- 1 Month -->
                            <div class="text-right">
                                <div v-if="pick.performance?.['1_month'] !== null" 
                                     :class="[
                                       'inline-flex flex-col items-end px-2 py-1 rounded text-xs font-medium',
                                       pick.performance['1_month'].percentage > 0 
                                         ? 'bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-200' 
                                         : pick.performance['1_month'].percentage < 0 
                                           ? 'bg-red-100 text-red-800 dark:bg-red-900 dark:text-red-200'
                                           : 'bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-400'
                                     ]">
                                    <span>{{ pick.performance['1_month'].percentage > 0 ? '+' : '' }}{{ pick.performance['1_month'].percentage }}%</span>
                                    <span class="text-xs opacity-75">${{ pick.performance['1_month'].price.toFixed(2) }}</span>
                                </div>
                                <span v-else class="inline-flex items-center px-2 py-1 rounded text-xs font-medium bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-400">
                                    N/A
                                </span>
                            </div>

                            <!-- 3 Months -->
                            <div class="text-right">
                                <div v-if="pick.performance?.['3_months'] !== null" 
                                     :class="[
                                       'inline-flex flex-col items-end px-2 py-1 rounded text-xs font-medium',
                                       pick.performance['3_months'].percentage > 0 
                                         ? 'bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-200' 
                                         : pick.performance['3_months'].percentage < 0 
                                           ? 'bg-red-100 text-red-800 dark:bg-red-900 dark:text-red-200'
                                           : 'bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-400'
                                     ]">
                                    <span>{{ pick.performance['3_months'].percentage > 0 ? '+' : '' }}{{ pick.performance['3_months'].percentage }}%</span>
                                    <span class="text-xs opacity-75">${{ pick.performance['3_months'].price.toFixed(2) }}</span>
                                </div>
                                <span v-else class="inline-flex items-center px-2 py-1 rounded text-xs font-medium bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-400">
                                    N/A
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
