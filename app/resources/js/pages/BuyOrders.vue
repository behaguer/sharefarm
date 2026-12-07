<script setup lang="ts">
import { computed } from 'vue'
import AppLayout from '@/layouts/AppLayout.vue'
import ExchangeBadge from '@/components/ExchangeBadge.vue'
import { buyOrders } from '@/routes'
import { type BreadcrumbItem } from '@/types'
import { Head } from '@inertiajs/vue3'
import { Receipt, DollarSign, ShoppingCart, TrendingUp } from 'lucide-vue-next'

interface BuyOrder {
  id: number
  ticker: string
  name: string
  exchange: string
  shares: number
  price_per_share: number
  total_cost_local?: number
  total_cost_usd?: number
  price_currency: string
  created_at: string
  order_date?: string
  exchange_rate?: number
}

interface Summary {
  total_orders: number
  total_shares: number
  total_value: number
}

const props = withDefaults(defineProps<{
  buyOrders: BuyOrder[]
  summary?: Summary
}>(), {
  buyOrders: () => [],
  summary: () => ({ total_orders: 0, total_shares: 0, total_value: 0 })
})

const breadcrumbs: BreadcrumbItem[] = [
  {
    title: 'Buy Orders',
    href: buyOrders().url,
  },
]

const formattedOrders = computed(() => {
  if (!props.buyOrders || !Array.isArray(props.buyOrders)) {
    return []
  }
  
  return props.buyOrders.map(order => {
    // Ensure all values are numbers before calling toFixed
    const totalCost = Number(order.total_cost_local || order.total_cost_usd || 0)
    const pricePerShare = Number(order.price_per_share || 0)
    const timestamp = order.order_date || order.created_at
    const utcTimestamp = timestamp
      ? /(?:Z|[+-]\d{2}:?\d{2})$/i.test(timestamp)
        ? timestamp
        : `${timestamp.replace(' ', 'T')}Z`
      : null
    const purchaseDate = utcTimestamp ? new Date(utcTimestamp) : null
    
    return {
      ...order,
      formatted_date: purchaseDate
        ? purchaseDate.toLocaleDateString('en-GB')
        : 'N/A',
      formatted_time: purchaseDate
        ? purchaseDate.toLocaleTimeString(undefined, {
            hour: '2-digit',
            minute: '2-digit',
            second: '2-digit',
          })
        : 'N/A',
      formatted_total: isNaN(totalCost) ? '0.00' : totalCost.toFixed(2),
      formatted_price: isNaN(pricePerShare) ? '0.00' : pricePerShare.toFixed(2)
    }
  })
})

const getCurrencySymbol = (currency: string) => {
  switch (currency) {
    case 'USD': return '$'
    case 'AUD': return 'A$'
    case 'NZD': return 'NZ$'
    default: return currency || '$'
  }
}
</script>

<template>
  <Head title="Buy Orders" />

  <AppLayout :breadcrumbs="breadcrumbs">
    <div class="flex h-full flex-1 flex-col gap-4 overflow-x-auto rounded-xl p-4">
      
      <!-- Summary Cards -->
      <div class="grid auto-rows-min gap-4 md:grid-cols-3">
        <!-- Total Orders -->
        <div class="relative overflow-hidden rounded-xl border border-sidebar-border/70 dark:border-sidebar-border bg-white dark:bg-gray-800 p-6">
          <div class="flex items-center justify-between">
            <div>
              <p class="text-sm font-medium text-gray-600 dark:text-gray-400">Total Orders</p>
              <p class="text-2xl font-bold text-gray-900 dark:text-gray-100">
                {{ (summary?.total_orders || 0).toLocaleString() }}
              </p>
            </div>
            <Receipt class="h-8 w-8 text-blue-600" />
          </div>
        </div>

        <!-- Total Shares -->
        <div class="relative overflow-hidden rounded-xl border border-sidebar-border/70 dark:border-sidebar-border bg-white dark:bg-gray-800 p-6">
          <div class="flex items-center justify-between">
            <div>
              <p class="text-sm font-medium text-gray-600 dark:text-gray-400">Total Shares</p>
              <p class="text-2xl font-bold text-gray-900 dark:text-gray-100">
                {{ (summary?.total_shares || 0).toLocaleString() }}
              </p>
            </div>
            <TrendingUp class="h-8 w-8 text-green-600" />
          </div>
        </div>

        <!-- Total Value -->
        <div class="relative overflow-hidden rounded-xl border border-sidebar-border/70 dark:border-sidebar-border bg-white dark:bg-gray-800 p-6">
          <div class="flex items-center justify-between">
            <div>
              <p class="text-sm font-medium text-gray-600 dark:text-gray-400">Total Invested</p>
              <p class="text-2xl font-bold text-gray-900 dark:text-gray-100">
                ${{ (summary?.total_value || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) }}
              </p>
            </div>
            <DollarSign class="h-8 w-8 text-purple-600" />
          </div>
        </div>
      </div>

      <!-- Orders Table -->
      <div class="relative flex-1 rounded-xl border border-sidebar-border/70 dark:border-sidebar-border bg-white dark:bg-gray-800">
        <div class="p-6">
          <div class="mb-6">
            <h3 class="text-lg font-semibold text-gray-900 dark:text-gray-100">Buy Order History</h3>
            <p class="text-sm text-gray-600 dark:text-gray-400">All your executed buy orders</p>
          </div>

          <div v-if="formattedOrders.length === 0" class="text-center py-12">
            <Receipt class="h-16 w-16 text-gray-400 dark:text-gray-600 mx-auto mb-4" />
            <h3 class="text-lg font-medium text-gray-900 dark:text-gray-100 mb-2">No Buy Orders Yet</h3>
            <p class="text-gray-600 dark:text-gray-400">You haven't executed any buy orders yet.</p>
          </div>

          <div v-else class="overflow-hidden">
            <!-- Table Header -->
            <div class="grid grid-cols-7 gap-4 p-3 bg-gray-50 dark:bg-gray-700 rounded-lg text-xs font-medium text-gray-600 dark:text-gray-400 mb-4">
              <div>Stock</div>
              <div class="text-right">Shares</div>
              <div class="text-right">Price/Share</div>
              <div class="text-right">Total Cost</div>
              <div class="text-center">Currency</div>
              <div class="text-center">Date</div>
              <div class="text-center">Time</div>
            </div>

            <!-- Table Rows -->
            <div class="space-y-3">
              <div 
                v-for="order in formattedOrders" 
                :key="order.id"
                class="grid grid-cols-7 gap-4 items-center p-4 rounded-lg border border-gray-200 dark:border-gray-700 hover:bg-gray-50 dark:hover:bg-gray-750"
              >
                <!-- Stock Info -->
                <div>
                  <div class="flex items-center gap-2">
                    <h4 class="font-medium text-gray-900 dark:text-gray-100">{{ order.ticker }}</h4>
                    <ExchangeBadge :exchange="order.exchange" />
                  </div>
                  <p class="text-sm text-gray-500 dark:text-gray-400">{{ order.name }}</p>
                </div>

                <!-- Shares -->
                <div class="text-right">
                  <p class="text-sm font-medium text-gray-900 dark:text-gray-100">
                    {{ (order.shares || 0).toLocaleString() }}
                  </p>
                </div>

                <!-- Price per Share -->
                <div class="text-right">
                  <p class="text-sm font-medium text-gray-900 dark:text-gray-100">
                    {{ getCurrencySymbol(order.price_currency) }}{{ order.formatted_price }}
                  </p>
                </div>

                <!-- Total Cost -->
                <div class="text-right">
                  <p class="text-sm font-medium text-gray-900 dark:text-gray-100">
                    {{ getCurrencySymbol(order.price_currency) }}{{ order.formatted_total }}
                  </p>
                </div>

                <!-- Currency -->
                <div class="text-center">
                  <span class="inline-flex items-center px-2 py-1 rounded-full text-xs font-medium bg-gray-100 text-gray-800 dark:bg-gray-700 dark:text-gray-200">
                    {{ order.price_currency || 'USD' }}
                  </span>
                </div>

                <!-- Date -->
                <div class="text-center">
                  <p class="text-sm text-gray-900 dark:text-gray-100">{{ order.formatted_date }}</p>
                </div>

                <!-- Time -->
                <div class="text-center">
                  <p class="text-sm text-gray-600 dark:text-gray-400">{{ order.formatted_time }}</p>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </AppLayout>
</template>