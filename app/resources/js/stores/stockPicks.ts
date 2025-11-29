import { defineStore } from 'pinia'
import { ref, computed } from 'vue'

export interface StockPick {
  id: number
  ticker: string
  name: string
  price: number | null
  current_price: number | null
  currency: string
  exchange: string
  created_at: string
  updated_at: string
  buy_order_complete: boolean | null
  stocks_purchased: number | null
  purchase_date: string | null
}

export const useStockPicksStore = defineStore('stockPicks', () => {
  // State
  const stockPicks = ref<StockPick[]>([])
  const loading = ref(false)
  const error = ref<string | null>(null)

  // Getters
  const hasStockPicks = computed(() => stockPicks.value.length > 0)
  const purchasedStocks = computed(() => 
    stockPicks.value.filter(pick => pick.buy_order_complete)
  )
  const pendingStocks = computed(() => 
    stockPicks.value.filter(pick => !pick.buy_order_complete)
  )

  // Actions
  async function fetchStockPicks() {
    console.log('Fetching stock picks from API...')
    loading.value = true
    error.value = null
    stockPicks.value = [] // Clear existing data to ensure fresh fetch
    
    try {
      const response = await fetch('/api/stock-picks', {
        method: 'GET',
        headers: {
          'Accept': 'application/json',
          'Cache-Control': 'no-cache',
          'X-CSRF-TOKEN': document.head.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || ''
        },
        cache: 'no-store'
      })

      if (!response.ok) {
        throw new Error(`Failed to fetch stock picks: ${response.statusText}`)
      }

      const data = await response.json()
      stockPicks.value = data.data || data || []
      console.log('Stock picks fetched:', stockPicks.value.length, 'items')
    } catch (err) {
      error.value = err instanceof Error ? err.message : 'Failed to fetch stock picks'
      console.error('Error fetching stock picks:', err)
    } finally {
      loading.value = false
    }
  }

  function setStockPicks(picks: StockPick[]) {
    stockPicks.value = picks
  }

  function addStockPick(pick: StockPick) {
    stockPicks.value.push(pick)
  }

  function updateStockPick(id: number, updates: Partial<StockPick>) {
    const index = stockPicks.value.findIndex(pick => pick.id === id)
    if (index !== -1) {
      stockPicks.value[index] = { ...stockPicks.value[index], ...updates }
    }
  }

  function removeStockPick(id: number) {
    const index = stockPicks.value.findIndex(pick => pick.id === id)
    if (index !== -1) {
      stockPicks.value.splice(index, 1)
    }
  }

  function clearStockPicks() {
    stockPicks.value = []
    error.value = null
  }

  return {
    // State
    stockPicks,
    loading,
    error,
    
    // Getters
    hasStockPicks,
    purchasedStocks,
    pendingStocks,
    
    // Actions
    fetchStockPicks,
    setStockPicks,
    addStockPick,
    updateStockPick,
    removeStockPick,
    clearStockPicks
  }
})