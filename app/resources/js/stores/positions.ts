import { defineStore } from 'pinia'
import { ref, computed } from 'vue'

export interface PerformancePeriod {
  price: number
  current_price: number
  historical_price: number | null
  change: number
  percentage: number
}

export interface Performance {
  '7_days': PerformancePeriod
  '14_days': PerformancePeriod
  '1_month': PerformancePeriod
  '3_months': PerformancePeriod
}

export interface Position {
  id: number
  user_id: number
  ticker: string
  name: string | null
  quantity: number
  average_cost_per_share: number | null
  current_price?: number
  cost_currency: string
  total_cost_basis: number
  total_cost_basis_usd: number
  market_value?: number
  unrealized_pnl: number
  unrealized_pnl_percentage: number
  first_trade_date: string | null
  last_trade_date: string | null
  last_price_update: string | null
  purchase_date?: string | null
  metadata: any
  created_at: string
  updated_at: string
  performance?: Performance
}

export const usePositionsStore = defineStore('positions', () => {
  // State
  const positions = ref<Position[]>([])
  const loading = ref(false)
  const error = ref<string | null>(null)

  // Getters
  const hasPositions = computed(() => positions.value.length > 0)
  const activePositions = computed(() => 
    positions.value.filter(position => position.quantity > 0)
  )
  const closedPositions = computed(() => 
    positions.value.filter(position => position.quantity === 0)
  )

  // Actions
  async function fetchPositions() {
    console.log('Fetching positions from API...')
    loading.value = true
    error.value = null
    positions.value = [] // Clear existing data to ensure fresh fetch
    
    try {
      const response = await fetch('/distribution/positions', {
        method: 'GET',
        headers: {
          'Accept': 'application/json',
          'Cache-Control': 'no-cache',
          'X-CSRF-TOKEN': document.head.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || ''
        },
        cache: 'no-store'
      })

      if (!response.ok) {
        throw new Error(`Failed to fetch positions: ${response.statusText}`)
      }

      const data = await response.json()
      positions.value = data.positions || []
      console.log('Positions fetched:', positions.value.length, 'items')
      console.log('Active positions:', activePositions.value.length)
    } catch (err) {
      error.value = err instanceof Error ? err.message : 'Failed to fetch positions'
      console.error('Error fetching positions:', err)
    } finally {
      loading.value = false
    }
  }

  function setPositions(newPositions: Position[]) {
    positions.value = newPositions
  }

  function addPosition(position: Position) {
    positions.value.push(position)
  }

  function updatePosition(id: number, updates: Partial<Position>) {
    const index = positions.value.findIndex(position => position.id === id)
    if (index !== -1) {
      positions.value[index] = { ...positions.value[index], ...updates }
    }
  }

  function removePosition(id: number) {
    const index = positions.value.findIndex(position => position.id === id)
    if (index !== -1) {
      positions.value.splice(index, 1)
    }
  }

  function clearPositions() {
    positions.value = []
    error.value = null
  }

  return {
    // State
    positions,
    loading,
    error,
    
    // Getters
    hasPositions,
    activePositions,
    closedPositions,
    
    // Actions
    fetchPositions,
    setPositions,
    addPosition,
    updatePosition,
    removePosition,
    clearPositions
  }
})