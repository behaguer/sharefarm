<script setup lang="ts">
import { onMounted, ref } from 'vue'
import AppLayout from '@/layouts/AppLayout.vue'
import { type BreadcrumbItem } from '@/types'
import { Head } from '@inertiajs/vue3'
import { Globe, RotateCw } from 'lucide-vue-next'
import axios from 'axios'

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Exchange Rates',
        href: '/exchange-rates',
    },
]

const displayRates = ref<Array<{
  code: string
  rate: number
  symbol: string
  flag: string
  name: string
  is_base: boolean
  rate_to_usd: number
  inverse_rate: number
}>>([])

const ratesLoading = ref(false)
const ratesError = ref<string | null>(null)
const lastUpdated = ref<string | null>(null)

// Fetch exchange rates from API (using database with auto-fetch fallback)
async function fetchExchangeRates() {
  try {
    ratesLoading.value = true
    ratesError.value = null
    
    const response = await axios.get('/api/exchange-rates')
    
    if (response.data.success) {
      displayRates.value = Object.values(response.data.data)
      lastUpdated.value = response.data.updated_at
      
      console.log('Exchange rates updated from database/API:', response.data.data)
    } else {
      ratesError.value = response.data.error || 'Failed to fetch exchange rates'
    }
  } catch (error) {
    console.error('Error fetching exchange rates:', error)
    ratesError.value = 'Failed to fetch current exchange rates'
  } finally {
    ratesLoading.value = false
  }
}

onMounted(() => {
  fetchExchangeRates()
})
</script>

<template>
    <Head title="Exchange Rates" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex h-full flex-1 flex-col gap-6 overflow-x-auto rounded-xl p-4">
            <!-- Header -->
            <div class="flex items-center justify-between">
                <div>
                    <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">Exchange Rates</h1>
                    <p class="text-gray-600 dark:text-gray-400 mt-1">
                        Current currency exchange rates for portfolio calculations
                    </p>
                </div>
                <button
                    @click="fetchExchangeRates"
                    :disabled="ratesLoading"
                    class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 hover:bg-blue-700 disabled:bg-blue-400 text-white rounded-lg transition-colors"
                >
                    <RotateCw :class="['h-4 w-4', ratesLoading && 'animate-spin']" />
                    Refresh Rates
                </button>
            </div>

            <!-- Last Updated Info -->
            <div v-if="lastUpdated" class="bg-blue-50 dark:bg-blue-900/20 border border-blue-200 dark:border-blue-800 rounded-lg p-4">
                <div class="flex items-center gap-2">
                    <Globe class="h-5 w-5 text-blue-600" />
                    <span class="text-sm font-medium text-blue-900 dark:text-blue-100">
                        Last Updated: {{ new Date(lastUpdated).toLocaleString() }}
                    </span>
                </div>
            </div>

            <!-- Loading State -->
            <div v-if="ratesLoading" class="flex items-center justify-center py-12">
                <div class="text-center">
                    <div class="animate-spin h-8 w-8 border-2 border-gray-300 border-t-blue-600 rounded-full mx-auto mb-4"></div>
                    <p class="text-gray-600 dark:text-gray-400">Fetching latest exchange rates...</p>
                </div>
            </div>

            <!-- Error State -->
            <div v-else-if="ratesError" class="bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 rounded-lg p-4">
                <div class="flex items-center gap-2">
                    <span class="text-red-600 dark:text-red-400 font-medium">Error:</span>
                    <span class="text-red-900 dark:text-red-100">{{ ratesError }}</span>
                </div>
            </div>

            <!-- Exchange Rates Grid -->
            <div v-else class="grid gap-6 md:grid-cols-2 lg:grid-cols-3">
                <div 
                    v-for="rate in displayRates" 
                    :key="rate.code"
                    class="relative overflow-hidden rounded-xl border border-sidebar-border/70 dark:border-sidebar-border bg-white dark:bg-gray-800 p-6"
                    :class="rate.is_base ? 'ring-2 ring-blue-200 dark:ring-blue-800' : ''"
                >
                    <!-- Base currency indicator -->
                    <div v-if="rate.is_base" class="absolute top-2 right-2">
                        <span class="inline-flex items-center px-2 py-1 rounded-full text-xs font-medium bg-blue-100 text-blue-800 dark:bg-blue-900 dark:text-blue-200">
                            Base
                        </span>
                    </div>

                    <div class="flex items-center justify-between mb-4">
                        <div class="flex items-center gap-3">
                            <span class="text-2xl">{{ rate.flag }}</span>
                            <div>
                                <h3 class="text-lg font-semibold text-gray-900 dark:text-gray-100">
                                    {{ rate.code }}
                                </h3>
                                <p class="text-sm text-gray-600 dark:text-gray-400">
                                    {{ rate.name }}
                                </p>
                            </div>
                        </div>
                        <span class="text-xl font-bold text-gray-500 dark:text-gray-400">
                            {{ rate.symbol }}
                        </span>
                    </div>

                    <div class="space-y-3">
                        <!-- Exchange Rate -->
                        <div class="flex justify-between items-center">
                            <span class="text-sm text-gray-600 dark:text-gray-400">Rate to USD:</span>
                            <span class="text-lg font-bold text-gray-900 dark:text-gray-100">
                                {{ Number(rate.rate_to_usd || rate.rate || 0).toFixed(6) }}
                            </span>
                        </div>

                        <!-- Inverse Rate -->
                        <div class="flex justify-between items-center">
                            <span class="text-sm text-gray-600 dark:text-gray-400">USD to {{ rate.code }}:</span>
                            <span class="text-lg font-bold text-gray-900 dark:text-gray-100">
                                {{ Number(rate.inverse_rate || (1 / (rate.rate_to_usd || rate.rate || 1))).toFixed(6) }}
                            </span>
                        </div>

                        <!-- Example Conversion -->
                        <div class="pt-3 border-t border-gray-200 dark:border-gray-700">
                            <p class="text-xs text-gray-500 dark:text-gray-400 mb-1">Examples:</p>
                            <div class="space-y-1">
                                <div class="flex justify-between text-xs">
                                    <span class="text-gray-600 dark:text-gray-400">$100 USD =</span>
                                    <span class="font-medium">
                                        {{ rate.symbol }}{{ (100 * (rate.inverse_rate || (1 / (rate.rate_to_usd || rate.rate || 1)))).toFixed(2) }}
                                    </span>
                                </div>
                                <div class="flex justify-between text-xs">
                                    <span class="text-gray-600 dark:text-gray-400">{{ rate.symbol }}100 =</span>
                                    <span class="font-medium">
                                        ${{ (100 * (rate.rate_to_usd || rate.rate || 0)).toFixed(2) }} USD
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Info Card -->
            <div class="bg-gray-50 dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-lg p-6">
                <h3 class="text-lg font-semibold text-gray-900 dark:text-gray-100 mb-3">
                    About Exchange Rates
                </h3>
                <div class="space-y-2 text-sm text-gray-600 dark:text-gray-400">
                    <p>• Exchange rates are automatically updated from reliable financial data sources</p>
                    <p>• Rates are used for converting foreign stock purchases to USD for portfolio calculations</p>
                    <p>• The base currency (USD) has a rate of 1.000000 and serves as the reference</p>
                    <p>• All portfolio values and remaining cash calculations use these rates</p>
                </div>
            </div>
        </div>
    </AppLayout>
</template>