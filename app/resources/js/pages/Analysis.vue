<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { Head, router } from '@inertiajs/vue3'
import * as echarts from 'echarts/core'
import { use } from 'echarts/core'
import { CanvasRenderer } from 'echarts/renderers'
import { BoxplotChart, ScatterChart, LineChart, CandlestickChart } from 'echarts/charts'
import {
  TitleComponent,
  TooltipComponent,
  GridComponent,
  DatasetComponent,
  LegendComponent,
  DataZoomComponent,
} from 'echarts/components'
import VChart from 'vue-echarts'
import AppLayout from '@/layouts/AppLayout.vue'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Badge } from '@/components/ui/badge'
import { analysis } from '@/routes'

// Register ECharts components
use([
  CanvasRenderer,
  BoxplotChart,
  ScatterChart,
  LineChart,
  CandlestickChart,
  TitleComponent,
  TooltipComponent,
  GridComponent,
  DatasetComponent,
  LegendComponent,
  DataZoomComponent,
])

interface BoxPlotData {
  boxPlot: number[]
  outliers: number[]
  priceHistory: Array<{
    date: string
    open: number
    high: number
    low: number
    close: number
  }>
  stats: {
    min: number
    max: number
    mean: number
    median: number
    volatility: number
    dataPoints: number
    period: string
  }
}

interface PositionData {
  ticker: string
  name: string
  quantity: number
  boxPlotData: BoxPlotData
}

interface Props {
  positions: PositionData[]
  selectedPeriod: string
  availablePeriods: Record<string, string>
}

const props = defineProps<Props>()

// Create a reactive reference to track the current period
const currentPeriod = ref(props.selectedPeriod)
const currentPositions = ref(props.positions)

// Watch for props changes and update reactive references
watch(() => props.selectedPeriod, (newPeriod) => {
  console.log('Props selectedPeriod changed to:', newPeriod)
  currentPeriod.value = newPeriod
})

watch(() => props.positions, (newPositions) => {
  console.log('Props positions changed, count:', newPositions.length)
  currentPositions.value = newPositions
})

// Debug props changes
console.log('Analysis component props:', {
  selectedPeriod: props.selectedPeriod,
  positionsCount: props.positions.length,
  availablePeriods: props.availablePeriods
})

const changePeriod = (period: string) => {
  console.log('Changing period to:', period)
  router.visit(`/analysis?period=${period}`, { 
    preserveScroll: true,
  })
}

const getChartOption = (position: PositionData) => {
  const data = position.boxPlotData
  
  // Prepare data for candlestick chart with box plot overlay
  const candlestickData = data.priceHistory.map(item => {
    // Ensure all values are valid numbers, default to 0 if null/undefined
    const open = parseFloat(item.open) || 0
    const close = parseFloat(item.close) || 0
    const low = parseFloat(item.low) || 0
    const high = parseFloat(item.high) || 0
    
    return [open, close, low, high]
  })
  
  const dates = data.priceHistory.map(item => item.date)
  
  return {
    title: {
      text: `${position.ticker} - Price Analysis`,
      textStyle: {
        fontSize: 16,
        fontWeight: 'bold',
      },
      left: 'center',
    },
    tooltip: {
      trigger: 'axis',
      formatter: (params: any) => {
        if (!params || params.length === 0) return ''
        
        const param = params[0]
        const dataIndex = param.dataIndex
        const priceData = data.priceHistory[dataIndex]
        
        if (!priceData) return ''
        
        // Safely format numbers with null checks
        const formatPrice = (value: any) => {
          const num = parseFloat(value)
          return isNaN(num) || value === null || value === undefined ? 'N/A' : `$${num.toFixed(2)}`
        }
        
        return `
          <div class="p-2">
            <div class="font-semibold">${priceData.date}</div>
            <div>Open: ${formatPrice(priceData.open)}</div>
            <div>High: ${formatPrice(priceData.high)}</div>
            <div>Low: ${formatPrice(priceData.low)}</div>
            <div>Close: ${formatPrice(priceData.close)}</div>
          </div>
        `
      },
    },
    grid: {
      left: '10%',
      right: '10%',
      bottom: '15%',
      top: '20%',
    },
    xAxis: {
      type: 'category',
      data: dates,
      boundaryGap: false,
      axisLabel: {
        formatter: (value: string) => {
          const date = new Date(value)
          return `${date.getMonth() + 1}/${date.getDate()}`
        },
        rotate: 45,
      },
    },
    yAxis: {
      type: 'value',
      name: 'Price ($)',
      nameLocation: 'middle',
      nameGap: 50,
      axisLabel: {
        formatter: '${value}',
      },
      scale: true,
    },
    series: [
      {
        name: 'Price',
        type: 'candlestick',
        data: candlestickData,
        itemStyle: {
          color: '#26a69a',
          color0: '#ef5350',
          borderColor: '#26a69a',
          borderColor0: '#ef5350',
        },
      },
      {
        name: 'Price Range',
        type: 'line',
        data: data.priceHistory.map(item => parseFloat(item.close) || 0),
        smooth: true,
        lineStyle: {
          width: 2,
          color: '#3b82f6',
        },
        areaStyle: {
          opacity: 0.1,
          color: '#3b82f6',
        },
      },
    ],
    dataZoom: [
      {
        type: 'inside',
        xAxisIndex: 0,
        filterMode: 'none',
      },
    ],
  }
}

const formatCurrency = (value: number): string => {
  return new Intl.NumberFormat('en-US', {
    style: 'currency',
    currency: 'USD',
  }).format(value)
}

const formatPercentage = (value: number): string => {
  return `${value.toFixed(2)}%`
}

// Computed to force chart re-render when data changes
const chartKey = computed(() => {
  return `${props.selectedPeriod}-${props.positions.length}-${Date.now()}`
})
</script>

<template>
  <Head title="Analysis" />

  <AppLayout>
    <template #header>
      <div class="flex flex-col space-y-4 sm:flex-row sm:items-center sm:justify-between sm:space-y-0">
        <div>
          <h2 class="text-xl font-semibold leading-tight text-gray-800">
            Portfolio Analysis
          </h2>
          <p class="mt-1 text-sm text-gray-600">
            Price analysis of your held positions showing candlestick charts and statistics
          </p>
        </div>
      </div>
    </template>

    <div class="py-6">
      <div class="mx-auto max-w-7xl space-y-6 px-4 sm:px-6 lg:px-8">
        
        <!-- Time Period Controls -->
        <div class="flex flex-wrap justify-center gap-2 rounded-lg border-sidebar-border/70 dark:border-sidebar-border bg-white dark:bg-gray-800 p-6 shadow">
          <h3 class="w-full text-center text-lg font-medium text-black dark:text-white mb-3">Analysis Period</h3>
          <Button
            v-for="(label, period) in availablePeriods"
            :key="period"
            :variant="currentPeriod === period ? 'default' : 'outline'"
            size="sm"
            @click="changePeriod(period)"
            class="min-w-[100px]"
          >
            {{ label }}
          </Button>
        </div>
        
        <!-- Summary Stats -->
        <div class="grid gap-4 md:grid-cols-2 lg:grid-cols-4">
          <Card>
            <CardHeader class="pb-2">
              <CardTitle class="text-sm font-medium">Total Positions</CardTitle>
            </CardHeader>
            <CardContent>
              <div class="text-2xl font-bold">{{ currentPositions.length }}</div>
              <p class="text-xs text-gray-600">
                Active holdings with price data
              </p>
            </CardContent>
          </Card>
          
          <Card>
            <CardHeader class="pb-2">
              <CardTitle class="text-sm font-medium">Analysis Period</CardTitle>
            </CardHeader>
            <CardContent>
              <div class="text-2xl font-bold">{{ availablePeriods[currentPeriod] }}</div>
              <p class="text-xs text-gray-600">
                Current timeframe
              </p>
            </CardContent>
          </Card>
          
          <Card>
            <CardHeader class="pb-2">
              <CardTitle class="text-sm font-medium">Avg Data Points</CardTitle>
            </CardHeader>
            <CardContent>
              <div class="text-2xl font-bold">
                {{
                  currentPositions.length > 0
                    ? Math.round(
                        currentPositions.reduce(
                          (sum, pos) => sum + pos.boxPlotData.stats.dataPoints,
                          0
                        ) / currentPositions.length
                      )
                    : 0
                }}
              </div>
              <p class="text-xs text-gray-600">
                Price data points per ticker
              </p>
            </CardContent>
          </Card>
          
          <Card>
            <CardHeader class="pb-2">
              <CardTitle class="text-sm font-medium">Avg Volatility</CardTitle>
            </CardHeader>
            <CardContent>
              <div class="text-2xl font-bold">
                {{
                  currentPositions.length > 0
                    ? formatPercentage(
                        currentPositions.reduce(
                          (sum, pos) => sum + pos.boxPlotData.stats.volatility,
                          0
                        ) / currentPositions.length
                      )
                    : '0%'
                }}
              </div>
              <p class="text-xs text-gray-600">
                Annualized volatility
              </p>
            </CardContent>
          </Card>
        </div>

        <!-- No positions message -->
        <div v-if="currentPositions.length === 0" class="text-center py-12">
          <div class="text-gray-500">
            <svg class="mx-auto h-12 w-12 text-gray-300" fill="none" viewBox="0 0 24 24" stroke="currentColor">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z" />
            </svg>
            <h3 class="mt-2 text-sm font-medium text-gray-900">No positions found</h3>
            <p class="mt-1 text-sm text-gray-500">
              You don't have any positions with price data for the selected period.
            </p>
          </div>
        </div>

        <!-- Price Analysis Charts -->
        <div v-else class="grid gap-6 md:grid-cols-1 lg:grid-cols-1">
          <Card v-for="position in currentPositions" :key="position.ticker" class="overflow-hidden">
            <CardHeader>
              <div class="flex items-center justify-between">
                <div>
                  <CardTitle class="flex items-center gap-2">
                    {{ position.ticker }} - {{ position.name }}
                    <Badge variant="secondary" class="text-xs">
                      {{ position.quantity }} shares
                    </Badge>
                  </CardTitle>
                  <CardDescription class="mt-1 grid grid-cols-2 gap-4 text-sm">
                    <span>Period: {{ availablePeriods[currentPeriod] }}</span>
                    <span>Volatility: {{ formatPercentage(position.boxPlotData.stats.volatility) }}</span>
                  </CardDescription>
                </div>
                <div class="text-right text-sm text-gray-600">
                  <div class="text-lg font-semibold">{{ formatCurrency(position.boxPlotData.stats.mean) }}</div>
                  <div class="text-xs">Average Price</div>
                </div>
              </div>
            </CardHeader>
            <CardContent>
              <!-- Price Chart -->
              <div class="h-[400px] w-full">
                <VChart
                  :key="`${position.ticker}-${currentPeriod}`"
                  :option="getChartOption(position)"
                  class="h-full w-full"
                  autoresize
                />
              </div>
              
              <!-- Statistics -->
              <div class="mt-4 grid grid-cols-2 gap-4 rounded-lg bg-white dark:bg-gray-800 p-4 sm:grid-cols-5">
                <div class="text-center">
                  <div class="text-xs font-medium text-gray-500">Min</div>
                  <div class="text-sm font-semibold">{{ formatCurrency(position.boxPlotData.stats.min) }}</div>
                </div>
                <div class="text-center">
                  <div class="text-xs font-medium text-gray-500">Mean</div>
                  <div class="text-sm font-semibold">{{ formatCurrency(position.boxPlotData.stats.mean) }}</div>
                </div>
                <div class="text-center">
                  <div class="text-xs font-medium text-gray-500">Median</div>
                  <div class="text-sm font-semibold">{{ formatCurrency(position.boxPlotData.stats.median) }}</div>
                </div>
                <div class="text-center">
                  <div class="text-xs font-medium text-gray-500">Max</div>
                  <div class="text-sm font-semibold">{{ formatCurrency(position.boxPlotData.stats.max) }}</div>
                </div>
                <div class="text-center">
                  <div class="text-xs font-medium text-gray-500">Data Points</div>
                  <div class="text-sm font-semibold">{{ position.boxPlotData.stats.dataPoints }}</div>
                </div>
              </div>
            </CardContent>
          </Card>
        </div>
      </div>
    </div>
  </AppLayout>
</template>