<template>
  <AppLayout title="Initial Portfolio Distribution">
    <div class="flex h-full flex-1 flex-col gap-6 p-6">
      <!-- Header -->
      <div class="flex items-center justify-between">
        <div>
          <h1 class="text-3xl font-bold">Initial Portfolio Distribution</h1>
          <p class="text-muted-foreground">
            Allocate your portfolio across your selected stocks with percentage-based distribution
          </p>
        </div>
        <Button
          @click="refreshPrices"
          :disabled="refreshing"
          variant="outline"
          size="sm"
        >
          <RefreshCw :class="['h-4 w-4 mr-1', { 'animate-spin': refreshing }]" />
          {{ refreshing ? 'Refreshing...' : 'Refresh Prices' }}
        </Button>
      </div>

      <div class="overflow-hidden bg-white shadow-xl dark:bg-gray-800 rounded-lg">
        <div class="p-6 lg:p-8">
            <!-- Starting Funds Section -->
            <div class="mb-8">
              <h3 class="text-lg font-medium text-gray-900 dark:text-gray-100 mb-4">
                Portfolio Settings
              </h3>
              <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                <div>
                  <label for="starting_funds" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">
                    Starting Funds (USD)
                  </label>
                  <div class="relative">
                    <span class="absolute left-3 top-1/2 transform -translate-y-1/2 text-gray-500">$</span>
                    <input
                      id="starting_funds"
                      :value="form.starting_funds.toLocaleString()"
                      type="text"
                      readonly
                      class="pl-8 block w-full rounded-md border-gray-300 bg-gray-50 shadow-sm dark:border-gray-600 dark:bg-gray-600 dark:text-gray-100 cursor-not-allowed"
                    />
                  </div>
                </div>
                
                <!-- Exchange Rates -->
                <div class="md:col-span-2">
                  <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">
                    Current Exchange Rates
                  </label>
                  <div class="p-3 bg-gray-50 dark:bg-gray-600 rounded-md">
                    <div v-if="ratesLoading" class="flex items-center space-x-2">
                      <div class="animate-spin h-4 w-4 border-2 border-gray-300 border-t-transparent rounded-full"></div>
                      <span class="text-sm text-gray-500 dark:text-gray-400">Loading rates...</span>
                    </div>
                    <div v-else-if="ratesError" class="text-red-500 text-sm">
                      Using fallback rates (API unavailable)
                    </div>
                    <div v-else class="flex items-center space-x-4 text-sm">
                      <div 
                        v-for="rate in displayRates" 
                        :key="rate.code"
                        class="flex items-center space-x-1"
                        :title="lastUpdated ? `Updated: ${new Date(lastUpdated).toLocaleString()}` : ''"
                      >
                        <span>{{ rate.flag }}</span>
                        <span class="font-medium">{{ rate.code }}</span>
                        <span v-if="rate.is_base" class="text-gray-500 dark:text-gray-400">
                          Base
                        </span>
                        <span v-else class="font-semibold">
                          {{ Number(rate.rate || 0).toFixed(2) }}
                        </span>
                      </div>
                    </div>
                  </div>
                </div>
              </div>
            </div>

            <!-- Stock Allocation Section -->
            <div class="mb-8">
              <h3 class="text-lg font-medium text-gray-900 dark:text-gray-100 mb-4">
                Stock Allocation
              </h3>
              
              <div v-if="!Array.isArray(stockPicks) || stockPicks.length === 0" class="text-gray-500 dark:text-gray-400 text-center py-8">
                <p>No stock picks found. <a :href="stockPicksRoute().url" class="text-blue-600 hover:text-blue-800">Add some stocks</a> to get started.</p>
              </div>

              <div v-else class="space-y-4">
                <div
                  v-for="(stock, index) in stockPicks.slice(0, 5)"
                  :key="stock.id"
                  class="p-4 border border-gray-200 dark:border-gray-700 rounded-lg"
                >
                  <div class="grid grid-cols-1 md:grid-cols-4 gap-4 items-center">
                    <!-- Stock Info -->
                    <div>
                      <div class="flex items-center gap-2">
                        <h4 class="font-medium text-gray-900 dark:text-gray-100">{{ stock.ticker }}</h4>
                        <span v-if="stock.buy_order_complete" class="inline-flex items-center px-2 py-1 rounded-full text-xs font-medium bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-200">
                          ✓ Purchased
                        </span>
                      </div>
                      <p class="text-sm text-gray-500 dark:text-gray-400">{{ stock.name }}</p>
                      <p class="text-sm text-gray-600 dark:text-gray-300">
                        ${{ formatPrice(stock.current_price || 0, stock.ticker) }} {{ stock.currency }}
                      </p>
                      <p v-if="lastPriceUpdate" class="text-xs text-gray-500 dark:text-gray-400 mt-1">
                        Last updated: {{ lastPriceUpdate }}
                      </p>
                      <p v-if="stock.buy_order_complete && stock.stocks_purchased" class="text-xs text-green-600 dark:text-green-400 mt-1">
                        {{ formatShares(stock.stocks_purchased, stock.ticker) }} shares purchased
                        <span v-if="stock.purchase_date" class="text-gray-500">
                          on {{ new Date(stock.purchase_date).toLocaleDateString() }}
                        </span>
                      </p>
                    </div>

                    <!-- Percentage Slider -->
                    <div>
                      <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">
                        Allocation: {{ form.allocations[index]?.percentage || 0 }}%
                      </label>
                      <input
                        v-model.number="form.allocations[index].percentage"
                        type="range"
                        min="0"
                        max="100"
                        step="1"
                        class="w-full h-2 bg-gray-200 rounded-lg appearance-none cursor-pointer dark:bg-gray-700"
                        @input="redistributePercentages(index)"
                        v-if="form.allocations[index]"
                      />
                    </div>

                    <!-- Calculated Values -->
                    <div class="text-sm">
                      <div class="flex items-center gap-2">
                        <span class="text-gray-600 dark:text-gray-300">Amount:</span>
                        <div v-if="editingAmount === index" class="flex items-center gap-1">
                          <span class="text-gray-500">$</span>
                          <input
                            v-model="editAmountValue"
                            @keyup.enter="updateFromAmount(index)"
                            @keyup.escape="editingAmount = null"
                            @blur="updateFromAmount(index)"
                            type="number"
                            step="0.01"
                            min="0"
                            :max="form.starting_funds"
                            class="w-20 px-1 py-0 text-xs border border-gray-300 rounded focus:outline-none focus:border-blue-500"
                            ref="amountInput"
                          />
                          <button @click="updateFromAmount(index)" class="text-green-600 text-xs">✓</button>
                          <button @click="editingAmount = null" class="text-red-600 text-xs">✗</button>
                        </div>
                        <button
                          v-else
                          @click="toggleAmountEdit(index)"
                          class="text-blue-600 hover:text-blue-800 underline focus:outline-none"
                        >
                          ${{ ((form.starting_funds * (form.allocations[index]?.percentage || 0)) / 100).toFixed(2) }} USD
                        </button>
                      </div>
                      <div class="flex items-center gap-2 mt-1">
                        <span class="text-gray-600 dark:text-gray-300">Shares:</span>
                        <div v-if="editingShares === index" class="flex items-center gap-1">
                          <input
                            v-model="editSharesValue"
                            @keyup.enter="updateFromShares(index)"
                            @keyup.escape="editingShares = null"
                            @blur="updateFromShares(index)"
                            type="number"
                            min="0"
                            :step="stock.ticker.includes('-USD') || stock.ticker.includes('BTC') || stock.ticker.includes('ETH') || stock.ticker.includes('HODL') ? '0.00000001' : '1'"
                            :placeholder="stock.ticker.includes('-USD') || stock.ticker.includes('BTC') || stock.ticker.includes('ETH') || stock.ticker.includes('HODL') ? 'e.g. 0.5' : 'e.g. 100'"
                            class="w-24 px-1 py-0 text-xs border border-gray-300 rounded focus:outline-none focus:border-blue-500"
                            ref="sharesInput"
                          />
                          <button @click="updateFromShares(index)" class="text-green-600 text-xs">✓</button>
                          <button @click="editingShares = null" class="text-red-600 text-xs">✗</button>
                        </div>
                        <button
                          v-else
                          @click="toggleSharesEdit(index)"
                          class="text-blue-600 hover:text-blue-800 underline focus:outline-none"
                        >
                          {{ formatShares(calculateShares(stock, index), stock.ticker) }}
                        </button>
                      </div>
                      <p class="text-gray-600 dark:text-gray-300 mt-1">
                        Cost: {{ calculateCost(stock, index) }}
                      </p>
                    </div>

                    <!-- Status -->
                    <div class="text-sm">
                      <span
                        v-if="stock.current_price && stock.current_price > 0"
                        class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-200"
                      >
                        Price Available
                      </span>
                      <span
                        v-else
                        class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-yellow-100 text-yellow-800 dark:bg-yellow-900 dark:text-yellow-200"
                      >
                        No Price Data
                      </span>
                      <p class="text-xs text-gray-500 mt-1" v-if="stock.last_updated">
                        Updated: {{ new Date(stock.last_updated).toLocaleString() }}
                      </p>
                    </div>
                  </div>
                </div>
              </div>
            </div>

            <!-- Total Allocation Display -->
            <div class="mb-8 p-4 bg-gray-50 dark:bg-gray-700 rounded-lg">
              <div class="flex justify-between items-center">
                <span class="text-lg font-medium text-gray-900 dark:text-gray-100">
                  Total Allocation:
                </span>
                <span
                  :class="{
                    'text-green-600': Math.abs(totalAllocation - 100) < 0.02 || (totalAllocation > 98 && totalAllocation <= 101),
                    'text-yellow-600': totalAllocation < 98 && totalAllocation > 0,
                    'text-red-600': totalAllocation > 101
                  }"
                  class="text-lg font-bold"
                >
                  {{ totalAllocation.toFixed(1) }}%
                </span>
              </div>
              <div class="mt-2">
                <div class="w-full bg-gray-200 rounded-full h-2 dark:bg-gray-600">
                  <div
                    :class="{
                      'bg-green-600': Math.abs(totalAllocation - 100) < 0.02 || (totalAllocation > 98 && totalAllocation <= 101),
                      'bg-yellow-600': totalAllocation < 98 && totalAllocation > 0,
                      'bg-red-600': totalAllocation > 101
                    }"
                    class="h-2 rounded-full transition-all duration-300"
                    :style="`width: ${Math.min(totalAllocation, 100)}%`"
                  ></div>
                </div>
              </div>
              <div class="mt-2 text-sm text-gray-600 dark:text-gray-400">
                <span v-if="Math.abs(totalAllocation - 100) < 0.01" class="text-green-600">
                  ✓ Perfect allocation - ready to generate buy orders
                </span>
                <span v-else-if="totalAllocation > 98 && totalAllocation <= 101" class="text-green-600">
                  ✓ Optimal allocation ({{ totalAllocation.toFixed(1) }}%) - maximizing fund utilization, ready for buy orders
                </span>
                <span v-else-if="totalAllocation < 98" class="text-yellow-600">
                  ⚠ {{ (100 - totalAllocation).toFixed(1) }}% unallocated - buy orders will use less than starting funds. Cash will be retained and contribute to your portfolio value.
                </span>
                <span v-else-if="totalAllocation > 101" class="text-red-600">
                  ✗ Over-allocated by {{ (totalAllocation - 100).toFixed(1) }}% - reduce allocations to generate buy orders
                </span>
              </div>
            </div>

            <!-- Remaining Funds Section -->
            <div v-if="totalRemainingFunds > 0.01" class="mb-6 p-4 bg-yellow-50 dark:bg-yellow-900/20 border border-yellow-200 dark:border-yellow-800 rounded-lg">
              <div class="flex justify-between items-center">
                <div>
                  <h4 class="text-sm font-medium text-yellow-800 dark:text-yellow-200">
                    Remaining Funds Available
                  </h4>
                  <p class="text-xs text-yellow-600 dark:text-yellow-300 mt-1">
                    Due to whole share purchases, ${{ totalRemainingFunds.toFixed(2) }} USD is unallocated
                  </p>
                  <p v-if="reallocatableFunds < totalRemainingFunds" class="text-xs text-yellow-500 dark:text-yellow-400 mt-1">
                    (${{ reallocatableFunds.toFixed(2) }} can be reallocated to additional shares)
                  </p>
                </div>
                <button
                  @click="reallocateRemainingFunds"
                  :disabled="reallocatableFunds <= 0.01"
                  :class="[
                    'px-3 py-1 text-white text-sm rounded focus:outline-none focus:ring-2',
                    reallocatableFunds <= 0.01
                      ? 'bg-gray-400 cursor-not-allowed' 
                      : 'bg-yellow-600 hover:bg-yellow-700 focus:ring-yellow-500'
                  ]"
                >
                  Reallocate Funds
                </button>
              </div>
            </div>

            <!-- Action Buttons -->
            <div class="flex space-x-4">
              <button
                @click="generateBuyOrders"
                :disabled="totalAllocation > 101 || buyOrdersLoading"
                class="px-6 py-2 bg-green-600 text-white rounded-md hover:bg-green-700 focus:outline-none focus:ring-2 focus:ring-green-500 focus:ring-offset-2 disabled:opacity-50 disabled:cursor-not-allowed"
              >
                <span v-if="buyOrdersLoading">Generating...</span>
                <span v-else>Generate Buy Orders</span>
              </button>
              
              <button
                @click="resetToEqual"
                class="px-6 py-2 bg-gray-600 text-white rounded-md hover:bg-gray-700 focus:outline-none focus:ring-2 focus:ring-gray-500 focus:ring-offset-2"
              >
                Reset to Equal (20% each)
              </button>
            </div>

            <!-- Buy Orders Modal -->
            <div
              v-if="showBuyOrders"
              class="fixed inset-0 z-50 overflow-y-auto"
              aria-labelledby="modal-title"
              role="dialog"
              aria-modal="true"
            >
              <div class="flex items-end justify-center min-h-screen pt-4 px-4 pb-20 text-center sm:block sm:p-0">
                <div
                  class="fixed inset-0 bg-gray-500 bg-opacity-75 transition-opacity z-40"
                  @click="showBuyOrders = false"
                ></div>

                <div class="inline-block align-bottom bg-white dark:bg-gray-800 rounded-lg text-left overflow-hidden shadow-xl transform transition-all sm:my-8 sm:align-middle sm:max-w-4xl sm:w-full relative z-50">
                  <div class="bg-white dark:bg-gray-800 px-4 pt-5 pb-4 sm:p-6 sm:pb-4">
                    <div class="sm:flex sm:items-start">
                      <div class="w-full">
                        <h3 class="text-lg leading-6 font-medium text-gray-900 dark:text-gray-100 mb-4">
                          Confirm Your Buy Orders
                        </h3>

                        <div class="space-y-4">
                          <div
                            v-for="order in buyOrders"
                            :key="order.ticker"
                            :class="[
                              'border rounded-lg p-4',
                              order.shares > 0 
                                ? 'border-gray-200 dark:border-gray-700' 
                                : 'border-gray-300 dark:border-gray-600 bg-gray-50 dark:bg-gray-700/50'
                            ]"
                          >
                            <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
                              <div>
                                <h4 class="font-medium text-gray-900 dark:text-gray-100">{{ order.ticker }}</h4>
                                <p class="text-sm text-gray-500 dark:text-gray-400">{{ order.name }}</p>
                              </div>
                              <div>
                                <p class="text-sm text-gray-600 dark:text-gray-300">Shares: {{ formatShares(order.shares, order.ticker, order.exchange) }}</p>
                                <p class="text-sm text-gray-600 dark:text-gray-300">@ ${{ formatPrice(Number(order.price_per_share) || 0, order.ticker) }} {{ order.currency }}</p>
                              </div>
                              <div>
                                <p class="text-sm text-gray-600 dark:text-gray-300">Total: ${{ (Number(order.total_cost) || 0).toFixed(2) }} {{ order.currency }}</p>
                                <p v-if="order.currency !== 'USD'" class="text-sm text-gray-600 dark:text-gray-300">≈ ${{ (order.total_cost_usd || 0).toFixed(2) }} USD</p>
                                <p class="text-sm text-gray-600 dark:text-gray-300">
                                  {{ Number(order.percentage) % 1 === 0 ? `${order.percentage}%` : `~${Math.round(order.percentage)}%` }} allocation
                                </p>
                                <p v-if="order.note" class="text-xs text-yellow-600 dark:text-yellow-400 italic">
                                  {{ order.note }}
                                </p>

                              </div>
                              <div>
                                <p><span class="text-xs px-2 py-1 bg-gray-100 dark:bg-gray-700 rounded">{{ order.currency }}</span></p>
                                  <p v-if="order.exchange_rate_text" class="text-xs text-blue-600 dark:text-blue-400 mt-2">
                                   ( {{ order.exchange_rate_text }} )
                                  </p>
                              </div>
                            </div>
                          </div>
                        </div>

                        <div class="mt-6 p-4 bg-gray-50 dark:bg-gray-700 rounded-lg">
                          <div class="grid grid-cols-1 md:grid-cols-3 gap-4 text-sm">
                            <div>
                              <span class="font-medium text-gray-900 dark:text-gray-100">Total Cost:</span>
                              <span class="ml-2 text-gray-600 dark:text-gray-300">${{ buyOrdersSummary.totalCost?.toFixed(2) || '0.00' }}</span>
                            </div>
                            <div>
                              <span class="font-medium text-gray-900 dark:text-gray-100">Starting Funds:</span>
                              <span class="ml-2 text-gray-600 dark:text-gray-300">${{ (Number(form.starting_funds) || 0).toFixed(2) }}</span>
                            </div>
                            <div>
                              <span class="font-medium text-gray-900 dark:text-gray-100">Remaining:</span>
                              <span class="ml-2 text-gray-600 dark:text-gray-300">${{ buyOrdersSummary.remainingFunds?.toFixed(2) || '0.00' }}</span>
                            </div>
                          </div>
                        </div>
                      </div>
                    </div>
                  </div>
                  <div class="bg-gray-50 dark:bg-gray-700 px-4 py-3 sm:px-6 sm:flex sm:flex-row-reverse">
                    <button
                      @click="showPurchaseConfirmation"
                      class="w-full inline-flex justify-center rounded-md border border-transparent shadow-sm px-4 py-2 bg-green-600 text-base font-medium text-white hover:bg-green-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-green-500 sm:ml-3 sm:w-auto sm:text-sm"
                    >
                      Confirm Purchase
                    </button>
                    <button
                      @click="showBuyOrders = false"
                      class="mt-3 w-full inline-flex justify-center rounded-md border border-gray-300 shadow-sm px-4 py-2 bg-white text-base font-medium text-gray-700 hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 sm:mt-0 sm:ml-3 sm:w-auto sm:text-sm dark:bg-gray-600 dark:text-gray-200 dark:border-gray-500 dark:hover:bg-gray-500"
                    >
                      Close
                    </button>
                  </div>
                </div>
              </div>
            </div>
        </div>
      </div>
    </div>

    <!-- Purchase Confirmation Modal -->
    <div v-if="showConfirmationModal" class="fixed inset-0 z-50 overflow-y-auto" aria-labelledby="modal-title" role="dialog" aria-modal="true">
      <div class="flex items-end justify-center min-h-screen pt-4 px-4 pb-20 text-center sm:block sm:p-0">
        <div class="fixed inset-0 bg-gray-500 bg-opacity-75 transition-opacity z-40" aria-hidden="true"></div>
        <span class="hidden sm:inline-block sm:align-middle sm:h-screen" aria-hidden="true">&#8203;</span>
        <div class="inline-block align-bottom bg-white dark:bg-gray-800 rounded-lg text-left overflow-hidden shadow-xl transform transition-all sm:my-8 sm:align-middle sm:max-w-lg sm:w-full relative z-50">
          <div class="bg-white dark:bg-gray-800 px-4 pt-5 pb-4 sm:p-6 sm:pb-4">
            <div class="sm:flex sm:items-start">
              <div class="mx-auto flex-shrink-0 flex items-center justify-center h-12 w-12 rounded-full bg-yellow-100 dark:bg-yellow-900 sm:mx-0 sm:h-10 sm:w-10">
                <svg class="h-6 w-6 text-yellow-600 dark:text-yellow-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-2.5L13.732 4c-.77-.833-1.964-.833-2.732 0L3.732 16.5c-.77.833.192 2.5 1.732 2.5z" />
                </svg>
              </div>
              <div class="mt-3 text-center sm:mt-0 sm:ml-4 sm:text-left">
                <h3 class="text-lg leading-6 font-medium text-gray-900 dark:text-gray-100" id="modal-title">
                  Confirm Stock Purchase
                </h3>
                <div class="mt-2">
                  <p class="text-sm text-gray-500 dark:text-gray-400">
                    Are you sure you want to purchase these stocks? This action cannot be undone.
                  </p>
                  
                  <div class="mt-4 bg-gray-50 dark:bg-gray-700 rounded-lg p-4">
                    <h4 class="text-sm font-medium text-gray-900 dark:text-gray-100 mb-2">Purchase Summary:</h4>
                    <div class="space-y-2">
                      <div v-for="order in buyOrders" :key="order.ticker" class="flex justify-between text-sm">
                        <span class="text-gray-600 dark:text-gray-400">{{ order.name }}:</span>
                        <span class="font-medium text-gray-900 dark:text-gray-100">
                          {{ formatShares(order.shares, order.ticker, order.exchange) }} shares @ ${{ formatPrice(Number(order.price_per_share) || 0, order.ticker) }} {{ order.price_currency }}
                        </span>
                      </div>
                      <div class="border-t border-gray-200 dark:border-gray-600 pt-2 mt-2">
                        <div class="flex justify-between text-sm font-medium">
                          <span class="text-gray-900 dark:text-gray-100">Total Orders:</span>
                          <span class="text-gray-900 dark:text-gray-100">{{ buyOrders.length }}</span>
                        </div>
                      </div>
                    </div>
                  </div>
                </div>
              </div>
            </div>
          </div>
          <div class="bg-gray-50 dark:bg-gray-700 px-4 py-3 sm:px-6 sm:flex sm:flex-row-reverse">
            <button
              @click="confirmPurchase"
              :disabled="confirmationLoading"
              class="w-full inline-flex justify-center rounded-md border border-transparent shadow-sm px-4 py-2 bg-red-600 text-base font-medium text-white hover:bg-red-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-red-500 sm:ml-3 sm:w-auto sm:text-sm disabled:opacity-50 disabled:cursor-not-allowed"
            >
              <span v-if="confirmationLoading">Confirming...</span>
              <span v-else>Yes, Purchase Stocks</span>
            </button>
            <button
              @click="showConfirmationModal = false"
              :disabled="confirmationLoading"
              class="mt-3 w-full inline-flex justify-center rounded-md border border-gray-300 shadow-sm px-4 py-2 bg-white text-base font-medium text-gray-700 hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 sm:mt-0 sm:ml-3 sm:w-auto sm:text-sm dark:bg-gray-600 dark:text-gray-200 dark:border-gray-500 dark:hover:bg-gray-500"
            >
              Cancel
            </button>
          </div>
        </div>
      </div>
    </div>
  </AppLayout>
</template>

<script setup lang="ts">
import { ref, computed, onMounted, watch } from 'vue'
import { useForm, router } from '@inertiajs/vue3'
import AppLayout from '@/layouts/AppLayout.vue'
import { Button } from '@/components/ui/button'
import { distribution, stockPicks as stockPicksRoute } from '@/routes'
import { RefreshCw } from 'lucide-vue-next'
import axios from 'axios'

interface StockPick {
  id: number
  ticker: string
  name: string
  current_price: number
  currency: string
  last_updated: string
  stocks_purchased?: number
  purchase_date?: string
  buy_order_complete?: boolean
}

interface Allocation {
  ticker: string
  percentage: number
}

interface BuyOrder {
  ticker: string
  name: string
  shares: number
  price_per_share: number
  price_currency: string
  total_cost: number
  total_cost_usd: number
  percentage: number
  allocated_amount: number
  currency: string
  exchange_rate: number
  exchange_rate_text?: string
  note?: string
}

interface BuyOrdersSummary {
  totalCost: number
  remainingFunds: number
}

const props = defineProps<{
  stockPicks: StockPick[]
  startingFunds: number
  allocations: Allocation[]
  detailedAllocations?: any[]
  totalAllocated: number
}>()

// Form setup
const form = useForm({
  starting_funds: props.startingFunds,
  allocations: [] as Allocation[]
})

// Buy orders
const showBuyOrders = ref(false)
const buyOrdersLoading = ref(false)
const buyOrders = ref<BuyOrder[]>([])

// Purchase confirmation modal
const showConfirmationModal = ref(false)
const confirmationLoading = ref(false)
const buyOrdersSummary = ref<BuyOrdersSummary>({ totalCost: 0, remainingFunds: 0 })

// Server-side shares preview
const sharesPreviews = ref<{ ticker: string; shares: number; percentage: number }[]>([])
const previewsLoading = ref(false)

// Refresh functionality
const refreshing = ref(false)
const lastPriceUpdate = ref<string | null>(null)

// Editing functionality
const editingAmount = ref<number | null>(null)
const editingShares = ref<number | null>(null)
const editAmountValue = ref('')
const editSharesValue = ref('')

// Exchange rates - fetched from database/API with auto-fetch fallback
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

// Conversion rates for calculations
const conversionRates = ref<Record<string, number>>({
  'USD': 1.0,
  'AUD': 1/1.55, // Fallback values
  'NZD': 1/1.75,
})

const ratesLoading = ref(false)
const ratesError = ref<string | null>(null)
const lastUpdated = ref<string | null>(null)

// Fetch exchange rates from API (using database with auto-fetch)
async function fetchExchangeRates() {
  try {
    ratesLoading.value = true
    ratesError.value = null
    
    console.log('Starting exchange rates fetch...')
    
    // Configure axios with CSRF token for Laravel
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content')
    
    const response = await axios.get('/api/exchange-rates', {
      headers: {
        'X-CSRF-TOKEN': csrfToken,
        'X-Requested-With': 'XMLHttpRequest'
      },
      withCredentials: true
    })
    
    console.log('API response received:', response.status, response.data)
    
    if (response.data.success) {
      displayRates.value = Object.values(response.data.data)
      lastUpdated.value = response.data.updated_at
      
      // Update conversion rates for calculations
      const newConversionRates: Record<string, number> = { 'USD': 1.0 }
      
      Object.values(response.data.data).forEach((rate: any) => {
        if (rate.rate_to_usd) {
          newConversionRates[rate.code] = rate.rate_to_usd // Foreign currency to USD
        }
      })
      
      conversionRates.value = newConversionRates
      console.log('Exchange rates updated from database/API:', newConversionRates)
    } else {
      ratesError.value = response.data.error || 'Failed to fetch exchange rates'
      console.log('API returned error:', response.data.error)
    }
  } catch (err) {
    const error = err as any
    console.error('Error fetching exchange rates:', error)
    console.log('Error details:', {
      message: error.message,
      response: error.response?.data,
      status: error.response?.status
    })
    ratesError.value = 'Failed to fetch current exchange rates'
  } finally {
    ratesLoading.value = false
  }
}

// Initialize allocations
onMounted(() => {
  initializeAllocations()
  updateSharesPreviews()
  fetchExchangeRates()
})

// Debounced preview update
// let previewTimeout: NodeJS.Timeout | null = null

// function debouncePreviewUpdate() {
//   if (previewTimeout) {
//     clearTimeout(previewTimeout)
//   }
//   previewTimeout = setTimeout(() => {
//     updateSharesPreviews()
//   }, 500) // Wait 500ms after last change
// }

// Watch for allocation changes to update previews
// watch(() => form.allocations, () => {
//   debouncePreviewUpdate()
// }, { deep: true })

// watch(() => form.starting_funds, () => {
//   debouncePreviewUpdate()
// })

const totalAllocation = computed(() => {
  // Calculate total allocated amount in USD based on actual allocations
  const startingFunds = form.starting_funds
  const allocations = form.allocations
  
  let totalAllocatedUSD = 0
  
  for (let i = 0; i < Math.min(props.stockPicks.length, 5); i++) {
    const stock = props.stockPicks[i]
    const allocation = allocations[i]
    
    if (stock && allocation && stock.current_price > 0 && allocation.percentage > 0) {
      const allocatedAmount = (startingFunds * allocation.percentage) / 100
      
      // Calculate actual shares that will be purchased (same logic as calculateShares)
      const exchangeRate = getExchangeRate('USD', stock.currency)
      const allocatedAmountInStockCurrency = allocatedAmount * exchangeRate
      
      // Determine if this is crypto
      const isCrypto = stock.ticker.includes('-USD') || stock.ticker.includes('BTC') || stock.ticker.includes('ETH') || stock.ticker.includes('HODL');
      
      // Use fractional shares for crypto, whole shares for traditional stocks
      const shares = isCrypto 
        ? allocatedAmountInStockCurrency / stock.current_price  // Allow fractional shares for crypto
        : Math.floor(allocatedAmountInStockCurrency / stock.current_price); // Whole shares for traditional stocks
      
      // Calculate actual cost in USD
      if (stock.currency === 'USD') {
        const actualCostUSD = shares * stock.current_price
        totalAllocatedUSD += actualCostUSD
      } else {
        const actualCostInStockCurrency = shares * stock.current_price
        const actualCostUSD = actualCostInStockCurrency * getExchangeRate(stock.currency, 'USD')
        totalAllocatedUSD += actualCostUSD
      }
    }
  }
  
  // Return percentage of starting funds actually allocated
  return startingFunds > 0 ? (totalAllocatedUSD / startingFunds) * 100 : 0
})

const totalRemainingFunds = computed(() => {
  // Force reactivity by accessing form values directly
  const startingFunds = form.starting_funds
  const allocations = form.allocations
  
  // Calculate total allocated funds based on percentages
  const totalAllocatedPercentage = allocations.reduce((sum, allocation) => sum + (allocation?.percentage || 0), 0)
  const totalAllocatedAmount = (startingFunds * totalAllocatedPercentage) / 100
  
  // Calculate actual money spent on whole shares
  let totalActualSpent = 0
  
  for (let i = 0; i < Math.min(props.stockPicks.length, 5); i++) {
    const stock = props.stockPicks[i]
    const allocation = allocations[i]
    
    if (stock && allocation && stock.current_price > 0 && allocation.percentage > 0) {
      const allocatedAmount = (startingFunds * allocation.percentage) / 100
      
      // Calculate shares inline to ensure reactivity
      const exchangeRate = getExchangeRate('USD', stock.currency)
      const allocatedAmountInStockCurrency = allocatedAmount * exchangeRate
      
      // Determine if this is crypto
      const isCrypto = stock.ticker.includes('-USD') || stock.ticker.includes('BTC') || stock.ticker.includes('ETH') || stock.ticker.includes('HODL');
      
      const shares = isCrypto 
        ? allocatedAmountInStockCurrency / stock.current_price  // Allow fractional shares for crypto
        : Math.floor(allocatedAmountInStockCurrency / stock.current_price); // Whole shares for traditional stocks
      
      if (stock.currency === 'USD') {
        const actualCost = shares * stock.current_price
        totalActualSpent += actualCost
      } else {
        const actualCostInStockCurrency = shares * stock.current_price
        const actualCostInUSD = actualCostInStockCurrency * getExchangeRate(stock.currency, 'USD')
        totalActualSpent += actualCostInUSD
      }
    }
  }
  
  // Remaining funds = Starting funds - Actual money spent on shares
  return Math.max(0, startingFunds - totalActualSpent)
})

const reallocatableFunds = computed(() => {
  // Ensure reactivity by accessing the computed value
  const totalRemainingFundsValue = totalRemainingFunds.value
  const allocations = form.allocations // Force reactivity
  
  if (totalRemainingFundsValue <= 0.01) return 0
  
  // Find the cheapest stock that we can buy with remaining funds
  let cheapestEligiblePrice = Infinity
  let hasEligibleStock = false
  let cheapestIsCrypto = false
  
  for (let i = 0; i < Math.min(props.stockPicks.length, 5); i++) {
    const stock = props.stockPicks[i]
    const allocation = allocations[i]
    
    if (stock && allocation && stock.current_price > 0) {
      const priceInUSD = stock.currency === 'USD' 
        ? stock.current_price 
        : stock.current_price * getExchangeRate(stock.currency, 'USD')
      
      if (priceInUSD <= totalRemainingFundsValue) {
        if (priceInUSD < cheapestEligiblePrice) {
          cheapestEligiblePrice = priceInUSD
          cheapestIsCrypto = stock.ticker.includes('-USD') || stock.ticker.includes('BTC') || stock.ticker.includes('ETH') || stock.ticker.includes('HODL');
        }
        hasEligibleStock = true
      }
    }
  }
  
  if (!hasEligibleStock) return 0
  
  // For crypto, we can use all remaining funds (fractional shares)
  // For stocks, calculate how much we can reallocate by buying whole shares
  if (cheapestIsCrypto) {
    return totalRemainingFundsValue
  } else {
    const maxShares = Math.floor(totalRemainingFundsValue / cheapestEligiblePrice)
    return maxShares * cheapestEligiblePrice
  }
})

function initializeAllocations() {
  const stockPicksArray = Array.isArray(props.stockPicks) ? props.stockPicks : []
  const allocationsArray = Array.isArray(props.allocations) ? props.allocations : []
  
  // Ensure we always have 5 allocation entries, even if fewer stocks exist
  form.allocations = []
  
  for (let i = 0; i < 5; i++) {
    const stock = stockPicksArray[i]
    if (stock) {
      // Find matching allocation by ticker, or use index-based lookup, or default to 20%
      const matchingAllocation = allocationsArray.find(alloc => alloc?.ticker === stock.ticker)
      const indexAllocation = allocationsArray[i]
      
      form.allocations[i] = {
        ticker: stock.ticker,
        percentage: matchingAllocation?.percentage || indexAllocation?.percentage || 20
      }
    } else {
      // Create placeholder for missing stocks
      form.allocations[i] = {
        ticker: `stock_${i + 1}`,
        percentage: 0
      }
    }
  }
}

function redistributePercentages(changedIndex: number) {
  const changedAllocation = form.allocations[changedIndex]
  let newValue = Number(changedAllocation.percentage) || 0
  
  // Calculate total of all other allocations (excluding the one being changed)
  const otherTotal = form.allocations.reduce((sum, alloc, index) => {
    return index === changedIndex ? sum : sum + (Number(alloc.percentage) || 0)
  }, 0)
  
  // Prevent the new value from making total exceed 100%
  const maxAllowed = 100 - otherTotal
  if (newValue > maxAllowed) {
    newValue = Math.max(0, maxAllowed)
    form.allocations[changedIndex].percentage = Math.round(newValue * 10) / 10
  }
  
  // No redistribution to other stocks - they keep their current values
  // This allows for totals less than 100% when percentages are reduced
}

function resetToEqual() {
  form.allocations.forEach(allocation => {
    allocation.percentage = 20
  })
}

function toggleAmountEdit(index: number) {
  if (editingAmount.value === index) {
    editingAmount.value = null
    return
  }
  
  editingAmount.value = index
  editingShares.value = null
  const currentAmount = (form.starting_funds * (form.allocations[index]?.percentage || 0)) / 100
  editAmountValue.value = currentAmount.toString()
}

function toggleSharesEdit(index: number) {
  if (editingShares.value === index) {
    editingShares.value = null
    return
  }
  
  editingShares.value = index
  editingAmount.value = null
  const currentShares = calculateShares(props.stockPicks[index], index)
  editSharesValue.value = currentShares.toString()
}

function updateFromAmount(index: number) {
  const amount = parseFloat(editAmountValue.value) || 0
  const maxAmount = form.starting_funds
  
  if (amount > maxAmount) {
    alert(`Amount cannot exceed starting funds of $${maxAmount.toFixed(2)}`)
    return
  }
  
  const newPercentage = (amount / form.starting_funds) * 100
  form.allocations[index].percentage = Math.min(100, Math.max(0, newPercentage))
  editingAmount.value = null
}

function updateFromShares(index: number) {
  const stock = props.stockPicks[index]
  
  // Determine if this is crypto
  const isCrypto = stock?.ticker.includes('-USD') || stock?.ticker.includes('BTC') || stock?.ticker.includes('ETH') || stock?.ticker.includes('HODL');
  
  // Parse shares as float for crypto, integer for stocks
  const shares = isCrypto ? parseFloat(editSharesValue.value) || 0 : parseInt(editSharesValue.value) || 0
  
  if (!stock?.current_price || stock.current_price <= 0) {
    alert('Cannot calculate amount: stock price not available')
    return
  }
  
  const exchangeRate = getExchangeRate('USD', stock.currency)
  const costInStockCurrency = shares * stock.current_price
  const costInUSD = costInStockCurrency * getExchangeRate(stock.currency, 'USD')
  
  if (costInUSD > form.starting_funds) {
    alert(`Cost of ${formatShares(shares, stock.ticker)} shares ($${costInUSD.toFixed(2)}) exceeds starting funds`)
    return
  }
  
  const newPercentage = (costInUSD / form.starting_funds) * 100
  form.allocations[index].percentage = Math.min(100, Math.max(0, newPercentage))
  editingShares.value = null
}

function reallocateRemainingFunds() {
  const remainingFunds = totalRemainingFunds.value
  
  if (remainingFunds <= 0.01) return
  
  // Find the cheapest stock that can accept additional shares
  let cheapestStock = null
  let cheapestPriceInUSD = Infinity
  
  for (let i = 0; i < Math.min(props.stockPicks.length, 5); i++) {
    const stock = props.stockPicks[i]
    const allocation = form.allocations[i]
    
    if (stock && allocation && stock.current_price > 0) {
      const priceInUSD = stock.currency === 'USD' 
        ? stock.current_price 
        : stock.current_price * getExchangeRate(stock.currency, 'USD')
      
      if (priceInUSD <= remainingFunds && priceInUSD < cheapestPriceInUSD) {
        cheapestStock = {
          index: i,
          stock,
          allocation,
          priceInUSD,
          currentPercentage: allocation.percentage
        }
        cheapestPriceInUSD = priceInUSD
      }
    }
  }
  
  if (!cheapestStock) {
    alert('No stocks can accommodate additional shares with the remaining funds')
    return
  }
  
  // Calculate how many shares we can buy with ALL remaining funds
  // Check if cheapest stock is crypto
  const isCrypto = cheapestStock.stock.ticker.includes('-USD') || cheapestStock.stock.ticker.includes('BTC') || cheapestStock.stock.ticker.includes('ETH') || cheapestStock.stock.ticker.includes('HODL');
  
  let maxAdditionalShares, totalAdditionalCost
  
  if (isCrypto) {
    // For crypto, we can buy fractional shares - use all remaining funds
    totalAdditionalCost = remainingFunds
    maxAdditionalShares = remainingFunds / cheapestStock.priceInUSD
  } else {
    // For stocks, calculate how many whole shares we can buy
    maxAdditionalShares = Math.floor(remainingFunds / cheapestStock.priceInUSD)
    totalAdditionalCost = maxAdditionalShares * cheapestStock.priceInUSD
  }
  
  if (maxAdditionalShares === 0 || totalAdditionalCost <= 0.01) {
    alert('Remaining funds are insufficient to purchase additional shares')
    return
  }
  
  // Calculate the new percentage allocation
  const additionalPercentage = (totalAdditionalCost / form.starting_funds) * 100
  const newPercentage = cheapestStock.currentPercentage + additionalPercentage
  
  // Update the allocation for the cheapest stock
  form.allocations[cheapestStock.index].percentage = newPercentage
  
  // Show success message
  const stockName = cheapestStock.stock.ticker
  const remainingAfterPurchase = remainingFunds - totalAdditionalCost
  
  alert(`Successfully purchased ${maxAdditionalShares} additional shares of ${stockName} for $${totalAdditionalCost.toFixed(2)}! Remaining unallocated: $${remainingAfterPurchase.toFixed(2)}`)
}

function calculateAllocations() {
  // This function can be used to recalculate when starting funds change
  // The reactive computed properties will handle the UI updates
}

async function updateSettings() {
  try {
    await form.post('/distribution/allocation', {
      preserveScroll: true,
      onSuccess: () => {
        // Handle successful update
      }
    })
  } catch (error) {
    console.error('Failed to update settings:', error)
  }
}

async function refreshPrices() {
  refreshing.value = true
  
  try {
    const response = await fetch('/stock-prices/refresh', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'X-CSRF-Token': document.head.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || ''
      }
    })
    
    if (response.ok) {
      // Set the last update timestamp
      lastPriceUpdate.value = new Date().toLocaleString()
      // Reload the page to get updated prices
      router.reload({ only: ['stockPicks'] })
    } else {
      console.error('Failed to refresh prices')
    }
  } catch (error) {
    console.error('Failed to refresh prices:', error)
  } finally {
    refreshing.value = false
  }
}

async function updateSharesPreviews() {
  if (previewsLoading.value) return
  
  previewsLoading.value = true
  try {
    const csrfToken = document.head.querySelector('meta[name="csrf-token"]')?.getAttribute('content')
    
    if (!csrfToken) {
      console.error('CSRF token not found in meta tag')
      alert('CSRF token not found. Please refresh the page and try again.')
      return
    }
    
    const response = await fetch('/distribution/preview-shares', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'X-CSRF-TOKEN': csrfToken,
        'Accept': 'application/json',
        'X-Requested-With': 'XMLHttpRequest'
      },
      body: JSON.stringify({
        starting_funds: form.starting_funds,
        allocations: form.allocations
      })
    })
    
    if (response.ok) {
      const data = await response.json()
      sharesPreviews.value = data.previews || []
    } else {
      console.error('Preview shares request failed:', response.status, response.statusText)
      if (response.status === 419) {
        alert('Session expired (419 error). Please refresh the page and try again.')
        window.location.reload()
      }
    }
  } catch (error) {
    console.error('Failed to update shares previews:', error)
  } finally {
    previewsLoading.value = false
  }
}

// Helper function to format price display based on asset type
function formatPrice(price: number, ticker: string): string {
  // Determine if this is crypto based on ticker pattern
  const isCrypto = ticker.includes('-USD') || ticker.includes('BTC') || ticker.includes('ETH') || ticker.includes('HODL');
  
  if (isCrypto) {
    // For crypto, show up to 4 decimal places to maintain precision for calculations
    return price.toFixed(4);
  } else {
    // For traditional stocks, show 2 decimal places
    return price.toFixed(2);
  }
}

// Helper function to format shares display based on asset type
function formatShares(shares: number, ticker: string, exchange?: string): string {
  // Determine if this is crypto based on ticker pattern or exchange
  const isCrypto = exchange === 'CRYPTO' || ticker.includes('-USD') || ticker.includes('BTC') || ticker.includes('ETH') || ticker.includes('HODL');
  
  if (isCrypto) {
    // For crypto, show up to 8 decimal places, removing trailing zeros
    return parseFloat(shares.toFixed(8)).toLocaleString('en-US', { minimumFractionDigits: 0, maximumFractionDigits: 8 });
  } else {
    // For traditional stocks, show whole numbers
    return Math.floor(shares).toLocaleString('en-US');
  }
}

function calculateShares(stock: StockPick, index: number) {
  // Use server-side preview if available
  const preview = sharesPreviews.value.find(p => p.ticker === stock.ticker)
  if (preview) {
    return preview.shares
  }
  
  // Fallback to client-side calculation if preview not available
  if (!form.allocations[index] || !stock.current_price || stock.current_price <= 0) {
    return 0
  }
  
  const allocatedAmountUSD = (form.starting_funds * (form.allocations[index]?.percentage || 0)) / 100
  const exchangeRate = getExchangeRate('USD', stock.currency)
  const allocatedAmountInStockCurrency = allocatedAmountUSD * exchangeRate
  
  // Determine if this is crypto
  const isCrypto = stock.ticker.includes('-USD') || stock.ticker.includes('BTC') || stock.ticker.includes('ETH') || stock.ticker.includes('HODL');
  
  return isCrypto 
    ? allocatedAmountInStockCurrency / stock.current_price  // Allow fractional shares for crypto
    : Math.floor(allocatedAmountInStockCurrency / stock.current_price); // Whole shares for traditional stocks
}

function calculateTotalEstimatedCost() {
  const stockPicksArray = Array.isArray(props.stockPicks) ? props.stockPicks : []
  let total = 0
  
  for (let i = 0; i < Math.min(stockPicksArray.length, 5); i++) {
    const stock = stockPicksArray[i]
    
    // Use same price selection logic as backend
    let price = null
    if (stock.latest_price && stock.latest_price > 0) {
      price = stock.latest_price
    } else if (stock.current_price && stock.current_price > 0) {
      price = stock.current_price
    }
    
    if (price && price > 0 && form.allocations[i]) {
      const allocatedAmountUSD = (form.starting_funds * (form.allocations[i]?.percentage || 0)) / 100
      const exchangeRate = getExchangeRate('USD', stock.currency)
      const allocatedAmountInStockCurrency = allocatedAmountUSD * exchangeRate
      
      // Determine if this is crypto
      const isCrypto = stock.ticker.includes('-USD') || stock.ticker.includes('BTC') || stock.ticker.includes('ETH') || stock.ticker.includes('HODL');
      
      const shares = isCrypto 
        ? allocatedAmountInStockCurrency / price  // Allow fractional shares for crypto
        : Math.floor(allocatedAmountInStockCurrency / price); // Whole shares for traditional stocks
      
      const costInStockCurrency = shares * price
      const costInUSD = costInStockCurrency / exchangeRate
      total += costInUSD
    }
  }
  
  return total
}

function calculateCost(stock: StockPick, index: number) {
  const shares = calculateShares(stock, index)
  if (shares === 0 || !stock.current_price) {
    return '$0.00'
  }
  
  const actualCostInStockCurrency = shares * stock.current_price
  const allocatedAmountUSD = (form.starting_funds * (form.allocations[index]?.percentage || 0)) / 100
  
  // If it's USD, show actual cost and remaining if different
  if (stock.currency === 'USD') {
    const remainder = allocatedAmountUSD - actualCostInStockCurrency
    if (Math.abs(remainder) > 0.01) {
      return `$${actualCostInStockCurrency.toFixed(2)} USD (+$${remainder.toFixed(2)} remaining)`
    }
    return `$${actualCostInStockCurrency.toFixed(2)} USD`
  }
  
  // For other currencies, show only the cost in foreign currency
  // The USD amount is already displayed in the "Amount" field above
  return `$${actualCostInStockCurrency.toFixed(2)} ${stock.currency}`
}

function getExchangeRate(fromCurrency: string, toCurrency: string): number {
  if (fromCurrency === toCurrency) return 1.0
  
  // Use API-fetched rates with fallback
  if (fromCurrency === 'USD') {
    // USD to foreign currency (use inverse of rate_to_usd)
    const rate = conversionRates.value[toCurrency]
    return rate ? (1 / rate) : getFallbackRate(fromCurrency, toCurrency)
  }
  
  if (toCurrency === 'USD') {
    // Foreign currency to USD
    return conversionRates.value[fromCurrency] || getFallbackRate(fromCurrency, toCurrency)
  }
  
  // Cross-currency conversion through USD
  const fromToUsd = conversionRates.value[fromCurrency]
  const toToUsd = conversionRates.value[toCurrency]
  
  if (fromToUsd && toToUsd) {
    return fromToUsd / toToUsd
  }
  
  return getFallbackRate(fromCurrency, toCurrency)
}

function getFallbackRate(fromCurrency: string, toCurrency: string): number {
  const rates: Record<string, number> = {
    'USD_AUD': 1.55,
    'USD_NZD': 1.75,
    'AUD_USD': 1/1.55, // 0.6451612903 - exact mathematical inverse
    'NZD_USD': 1/1.75, // 0.5714285714 - exact mathematical inverse
    'AUD_NZD': 1.13,
    'NZD_AUD': 0.88
  }
  
  const key = `${fromCurrency}_${toCurrency}`
  return rates[key] || 1.0
}

async function generateBuyOrders() {
  buyOrdersLoading.value = true
  
  try {
    const csrfToken = document.head.querySelector('meta[name="csrf-token"]')?.getAttribute('content')
    
    if (!csrfToken) {
      alert('CSRF token not found. Please refresh the page and try again.')
      throw new Error('CSRF token not found. Please refresh the page and try again.')
    }
    
    const response = await fetch('/distribution/buy-orders', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'X-CSRF-TOKEN': csrfToken,
        'Accept': 'application/json',
        'X-Requested-With': 'XMLHttpRequest'
      },
      body: JSON.stringify({
        starting_funds: form.starting_funds,
        allocations: form.allocations
      })
    })
    
    if (!response.ok) {
      const text = await response.text()
      console.error('Server response:', response.status, text)
      throw new Error(`Server error: ${response.status}`)
    }
    
    const data = await response.json()
    
    if (data.buyOrders && Array.isArray(data.buyOrders)) {
      buyOrders.value = data.buyOrders
      buyOrdersSummary.value = {
        totalCost: data.totalCost || 0,
        remainingFunds: data.remainingFunds || 0
      }
      
      // Debug logging to compare with dashboard values
      console.log('=== BUY ORDERS GENERATED ===')
      console.log('Total Cost USD:', data.totalCost)
      console.log('Buy Orders:', data.buyOrders.map(order => ({
        ticker: order.ticker,
        shares: order.shares,
        cost_usd: order.total_cost_usd
      })))
      console.log('===============================')
      
      showBuyOrders.value = true
    } else {
      console.error('Invalid response format:', data)
      alert('Invalid response from server. Please try again.')
    }
  } catch (error) {
    console.error('Failed to generate buy orders:', error)
    alert('Failed to generate buy orders. Please check the console for details.')
  } finally {
    buyOrdersLoading.value = false
  }
}

function showPurchaseConfirmation() {
  if (buyOrders.value.length === 0) {
    alert('No buy orders available. Please generate buy orders first.')
    return
  }
  showConfirmationModal.value = true
}

async function confirmPurchase() {
  if (buyOrders.value.length === 0) return
  
  confirmationLoading.value = true
  
  try {
    const response = await fetch('/distribution/confirm-purchase', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'X-CSRF-TOKEN': document.head.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '',
        'Accept': 'application/json',
        'X-Requested-With': 'XMLHttpRequest'
      },
      body: JSON.stringify({
        buy_orders: buyOrders.value.map(order => ({
          ticker: order.ticker,
          name: order.name,
          shares: order.shares,
          price_per_share: order.price_per_share,
          price_currency: order.price_currency,
          total_cost: order.total_cost,
          total_cost_usd: order.total_cost_usd,
          exchange_rate: order.exchange_rate,
          exchange_rate_text: order.exchange_rate_text,
          percentage: order.percentage,
          allocated_amount: order.allocated_amount,
          currency: order.price_currency
        }))
      })
    })
    
    const data = await response.json()
    
    if (data.success) {
      // Debug logging for comparison with dashboard
      console.log('=== PURCHASE CONFIRMED ===')
      console.log('Total Value USD from confirmPurchase:', data.total_value_usd || 'not provided')
      console.log('Buy Orders Total Cost:', buyOrdersSummary.value.totalCost)
      console.log('Purchase Date:', data.purchase_date)
      console.log('==========================')
      
      alert(`Purchase confirmed successfully! ${buyOrders.value.length} orders executed on ${new Date(data.purchase_date).toLocaleString()}`)
      showConfirmationModal.value = false
      showBuyOrders.value = false
      // Redirect to dashboard to view purchased stocks
      router.visit('/dashboard')
    } else {
      alert('Purchase failed. Please try again.')
    }
  } catch (error) {
    console.error('Failed to confirm purchase:', error)
    alert('Purchase confirmation failed. Please try again.')
  } finally {
    confirmationLoading.value = false
  }
}
</script>