<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Separator } from '@/components/ui/separator';
import { dashboard, stockPicks, distribution } from '@/routes';
import { type BreadcrumbItem } from '@/types';
import { Head, useForm } from '@inertiajs/vue3';
import { Search, X, TrendingUp, Building2, RefreshCw, DollarSign, ArrowRight } from 'lucide-vue-next';
import { computed, ref } from 'vue';

interface Ticker {
    symbol: string;
    display: string;
    exchange: 'ASX' | 'NZX' | 'NASDAQ' | 'NYSE' | 'CRYPTO';
    name: string;
    price?: number;
    currency?: string;
    formatted_price?: string;
    price_updated_at?: string;
}

interface Props {
    asxTickers: Ticker[];
    nzxTickers: Ticker[];
    nasdaqTickers: Ticker[];
    nyseTickers: Ticker[];
    cryptoTickers: Ticker[];
    currentPicks: Ticker[];
    remainingCash: number;
    hasExistingOrders: boolean;
    canPurchase: boolean;
}

const props = defineProps<Props>();

const searchQuery = ref('');
const selectedPicks = ref<Ticker[]>([...props.currentPicks]);

const form = useForm({
    picks: selectedPicks.value,
});

const isRefreshing = ref(false);

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Dashboard',
        href: dashboard().url,
    },
    {
        title: 'Stock Picks',
        href: stockPicks().url,
    },
];

// Combine all tickers for searching
const allTickers = computed(() => [...props.asxTickers, ...props.nzxTickers, ...props.nasdaqTickers, ...props.nyseTickers, ...props.cryptoTickers]);

// Filter tickers based on search query
const filteredTickers = computed(() => {
    if (!searchQuery.value) return allTickers.value;
    
    const query = searchQuery.value.toLowerCase();
    return allTickers.value.filter(ticker =>
        ticker.symbol.toLowerCase().includes(query) ||
        ticker.display.toLowerCase().includes(query) ||
        ticker.name.toLowerCase().includes(query)
    );
});

// Check if ticker is already selected
const isSelected = (ticker: Ticker) => {
    return selectedPicks.value.some(pick => pick.display === ticker.display);
};

// Add ticker to picks
const addTicker = (ticker: Ticker) => {
    if (selectedPicks.value.length >= 5 || isSelected(ticker)) return;
    
    selectedPicks.value.push(ticker);
    form.picks = selectedPicks.value;
};

// Remove ticker from picks
const removeTicker = (ticker: Ticker) => {
    selectedPicks.value = selectedPicks.value.filter(pick => pick.display !== ticker.display);
    form.picks = selectedPicks.value;
};

// Save picks
const savePicks = () => {
    form.post(stockPicks().url, {
        preserveScroll: true,
        onSuccess: (page: any) => {
            // Update the selected picks with the fresh data from the server
            if (page.props.currentPicks && Array.isArray(page.props.currentPicks)) {
                selectedPicks.value = [...page.props.currentPicks];
                form.picks = selectedPicks.value;
            }
        }
    });
};

// Refresh prices for current picks
const refreshPrices = () => {
    if (selectedPicks.value.length === 0) return;
    
    isRefreshing.value = true;
    
    // Create a temporary form with refresh flag
    const refreshForm = useForm({
        picks: selectedPicks.value,
        refresh_prices: true
    });
    
    refreshForm.post(stockPicks().url, {
        preserveScroll: true,
        onSuccess: (page: any) => {
            isRefreshing.value = false;
            // Update the selected picks with the fresh data from the server
            if (page.props.currentPicks && Array.isArray(page.props.currentPicks)) {
                selectedPicks.value = [...page.props.currentPicks];
                form.picks = selectedPicks.value;
            }
        },
        onError: () => {
            isRefreshing.value = false;
        }
    });
};

// Check if any picks have missing prices
const hasMissingPrices = computed(() => {
    return selectedPicks.value.some(pick => !pick.price);
});

// Count picks with prices vs without
const priceStats = computed(() => {
    const withPrices = selectedPicks.value.filter(pick => pick.price).length;
    const total = selectedPicks.value.length;
    return { withPrices, total, missing: total - withPrices };
});

// Check if any picks have prices
const hasPicksWithPrices = computed(() => {
    return selectedPicks.value.some(pick => pick.formatted_price);
});

// Check if user has complete set of 5 saved stocks AND can still make purchases
const hasCompletePortfolio = computed(() => {
    return selectedPicks.value.length === 5 && 
           selectedPicks.value.length === props.currentPicks.length &&
           props.canPurchase;
});

// Navigate to distribution page
const goToDistribution = () => {
    window.location.href = distribution().url;
};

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
        bgClass: 'bg-white-100 dark:bg-white-900',
        textClass: 'text-white-800 dark:text-white-200'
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
</script>

<template>
    <Head title="Stock Picks" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex h-full flex-1 flex-col gap-6 p-6">
            <!-- Header -->
            <div class="flex items-center justify-between">
                <div>
                    <h1 class="text-3xl font-bold">Stock Picks</h1>
                    <p class="text-muted-foreground">
                        Select up to 5 tickers from ASX, NZX, NASDAQ, NYSE exchanges, and cryptocurrencies
                        <span v-if="props.remainingCash > 0" class="block text-sm mt-1">
                            💰 Available funds: ${{ props.remainingCash.toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2}) }}
                        </span>
                    </p>
                    <div v-if="selectedPicks.length > 0" class="mt-2 space-y-1">
                        <div v-if="!props.canPurchase && props.hasExistingOrders" class="flex items-center gap-1 text-sm text-red-600 dark:text-red-400 font-medium">
                            <X class="h-4 w-4" />
                            <span>❌ You already have active buy orders. Cannot create new orders until these are completed.</span>
                        </div>
                        <div v-else-if="!props.canPurchase && props.remainingCash <= 0" class="flex items-center gap-1 text-sm text-red-600 dark:text-red-400 font-medium">
                            <X class="h-4 w-4" />
                            <span>❌ Insufficient funds: You have ${{ props.remainingCash.toFixed(2) }} remaining. Cannot create new orders.</span>
                        </div>
                        <div v-else-if="hasCompletePortfolio" class="flex items-center gap-1 text-sm text-green-600 dark:text-green-400 font-medium">
                            <TrendingUp class="h-4 w-4" />
                            <span>✨ Portfolio complete! You can now set up your distribution strategy.</span>
                        </div>
                        <div v-else-if="isRefreshing" class="flex items-center gap-1 text-sm text-blue-600 dark:text-blue-400">
                            <RefreshCw class="h-4 w-4 animate-spin" />
                            <span>Fetching latest prices from external data sources...</span>
                        </div>
                        <div v-else-if="priceStats.withPrices > 0" class="flex items-center gap-1 text-sm text-green-600 dark:text-green-400">
                            <DollarSign class="h-4 w-4" />
                            <span>{{ priceStats.withPrices }}/{{ priceStats.total }} picks have current prices</span>
                        </div>
                        <div v-else-if="hasMissingPrices" class="flex items-center gap-1 text-sm text-amber-600 dark:text-amber-400">
                            <RefreshCw class="h-4 w-4" />
                            <span>{{ priceStats.missing }} picks need price data - click "Refresh Prices" to fetch from external sources (may take a few seconds)</span>
                        </div>
                    </div>
                </div>
                <div class="flex items-center gap-2">
                    <Button 
                        v-if="selectedPicks.length > 0 && hasMissingPrices && !isRefreshing"
                        @click="refreshPrices" 
                        :disabled="form.processing || isRefreshing"
                        variant="outline"
                        size="sm"
                    >
                        <RefreshCw :class="['h-4 w-4 mr-1', { 'animate-spin': isRefreshing }]" />
                        {{ isRefreshing ? 'Fetching...' : 'Refresh Prices' }}
                    </Button>
                    <Button 
                        @click="savePicks" 
                        :disabled="selectedPicks.length === 0 || form.processing"
                        class="min-w-[100px]"
                    >
                        {{ form.processing ? 'Saving...' : 'Save Picks' }}
                    </Button>
                    <Button 
                        v-if="hasCompletePortfolio"
                        @click="goToDistribution"
                        :disabled="!props.canPurchase"
                        class="min-w-[150px] bg-green-600 hover:bg-green-700 disabled:bg-gray-400 disabled:cursor-not-allowed"
                    >
                        <ArrowRight class="h-4 w-4 mr-1" />
                        Go to Distribution
                    </Button>
                </div>
            </div>

            <div class="grid gap-6 lg:grid-cols-3">
                <!-- Current Picks -->
                <div class="lg:col-span-1">
                    <Card>
                        <CardHeader>
                            <CardTitle class="flex items-center gap-2">
                                <TrendingUp class="h-5 w-5" />
                                Your Picks
                            </CardTitle>
                            <CardDescription>
                                {{ selectedPicks.length }}/5 assets selected
                            </CardDescription>
                        </CardHeader>
                        <CardContent class="space-y-3">
                            <div v-if="selectedPicks.length === 0" class="text-center py-8 text-muted-foreground">
                                No assets selected yet
                            </div>
                            
                            <div
                                v-for="pick in selectedPicks"
                                :key="pick.display"
                                class="flex items-center justify-between rounded-lg border p-3"
                            >
                                <div class="flex items-center gap-3">
                                    <Building2 class="h-4 w-4 text-muted-foreground" />
                                    <div class="flex-1">
                                        <div class="font-medium">{{ pick.display }}</div>
                                        <div class="flex items-center gap-2 mt-1">
                                            <Badge 
                                                :variant="getExchangeStyle(pick.exchange).variant" 
                                                :class="[
                                                    'text-xs',
                                                    getExchangeStyle(pick.exchange).bgClass,
                                                    getExchangeStyle(pick.exchange).textClass
                                                ]"
                                            >
                                                {{ pick.exchange }}
                                            </Badge>
                                            <div v-if="pick.formatted_price" class="text-sm font-medium text-green-600 dark:text-green-400">
                                                {{ pick.formatted_price }}
                                            </div>
                                            <div v-else class="text-sm font-medium text-amber-600 dark:text-amber-400">
                                                No price data
                                            </div>
                                        </div>
                                        <div v-if="pick.price_updated_at" class="text-xs text-muted-foreground mt-1">
                                            Updated {{ pick.price_updated_at }}
                                        </div>
                                        <div v-else-if="!pick.price" class="text-xs text-muted-foreground mt-1">
                                            Click "Refresh Prices" to fetch current data
                                        </div>
                                    </div>
                                </div>
                                <Button
                                    variant="ghost"
                                    size="sm"
                                    @click="removeTicker(pick)"
                                    class="h-8 w-8 p-0"
                                >
                                    <X class="h-4 w-4" />
                                </Button>
                            </div>
                            
                            <div v-if="selectedPicks.length > 0 && selectedPicks.length < 5" 
                                 class="text-sm text-muted-foreground text-center pt-2">
                                You can select {{ 5 - selectedPicks.length }} more {{ selectedPicks.length === 4 ? 'asset' : 'assets' }}
                            </div>
                        </CardContent>
                    </Card>
                </div>

                <!-- Available Stocks -->
                <div class="lg:col-span-2">
                    <Card>
                        <CardHeader>
                            <CardTitle>Available Assets</CardTitle>
                            <CardDescription>
                                Search and select from {{ allTickers.length }} available stocks and crypto tickers
                            </CardDescription>
                            
                            <!-- Search -->
                            <div class="relative">
                                <Search class="absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
                                <Input
                                    v-model="searchQuery"
                                    placeholder="Search tickers (e.g., AAPL, CBA, AIR, BTC-USD, HODL)..."
                                    class="pl-9"
                                />
                            </div>
                        </CardHeader>
                        <CardContent>
                            <!-- Exchange Stats -->
                            <div class="flex flex-wrap gap-4 mb-4 text-sm text-muted-foreground">
                                <div class="flex items-center gap-1">
                                    <Badge :variant="getExchangeStyle('ASX').variant" :class="['text-xs', getExchangeStyle('ASX').bgClass, getExchangeStyle('ASX').textClass]">ASX</Badge>
                                    {{ asxTickers.length }} tickers
                                </div>
                                <div class="flex items-center gap-1">
                                    <Badge :variant="getExchangeStyle('NZX').variant" :class="['text-xs', getExchangeStyle('NZX').bgClass, getExchangeStyle('NZX').textClass]">NZX</Badge>
                                    {{ nzxTickers.length }} tickers
                                </div>
                                <div class="flex items-center gap-1">
                                    <Badge :variant="getExchangeStyle('NASDAQ').variant" :class="['text-xs', getExchangeStyle('NASDAQ').bgClass, getExchangeStyle('NASDAQ').textClass]">NASDAQ</Badge>
                                    {{ nasdaqTickers.length }} tickers
                                </div>
                                <div class="flex items-center gap-1">
                                    <Badge :variant="getExchangeStyle('NYSE').variant" :class="['text-xs', getExchangeStyle('NYSE').bgClass, getExchangeStyle('NYSE').textClass]">NYSE</Badge>
                                    {{ nyseTickers.length }} tickers
                                </div>
                                <div class="flex items-center gap-1">
                                    <Badge :variant="getExchangeStyle('CRYPTO').variant" :class="['text-xs', getExchangeStyle('CRYPTO').bgClass, getExchangeStyle('CRYPTO').textClass]">CRYPTO</Badge>
                                    {{ cryptoTickers.length }} tickers
                                </div>
                            </div>
                            
                            <Separator class="mb-4" />
                            
                            <!-- Ticker Grid -->
                            <div class="grid gap-2 max-h-[500px] overflow-y-auto">
                                <div
                                    v-for="ticker in filteredTickers.slice(0, 50)"
                                    :key="ticker.display"
                                    :class="[
                                        'flex items-center justify-between rounded-lg border p-3 transition-colors hover:bg-muted/50',
                                        isSelected(ticker) ? 'bg-muted border-primary' : '',
                                        selectedPicks.length >= 5 && !isSelected(ticker) ? 'opacity-50' : ''
                                    ]"
                                >
                                    <div class="flex items-center gap-3">
                                        <Building2 class="h-4 w-4 text-muted-foreground" />
                                        <div>
                                            <div class="font-medium">{{ ticker.display }}</div>
                                            <div class="text-sm text-muted-foreground">{{ ticker.symbol }}</div>
                                        </div>
                                    </div>
                                    
                                    <div class="flex items-center gap-2">
                                        <Badge 
                                            :variant="getExchangeStyle(ticker.exchange).variant" 
                                            :class="[
                                                'text-xs',
                                                getExchangeStyle(ticker.exchange).bgClass,
                                                getExchangeStyle(ticker.exchange).textClass
                                            ]"
                                        >
                                            {{ ticker.exchange }}
                                        </Badge>
                                        
                                        <Button
                                            v-if="!isSelected(ticker)"
                                            variant="outline"
                                            size="sm"
                                            @click="addTicker(ticker)"
                                            :disabled="selectedPicks.length >= 5"
                                            class="h-8"
                                        >
                                            Add
                                        </Button>
                                        
                                        <Button
                                            v-else
                                            variant="secondary"
                                            size="sm"
                                            @click="removeTicker(ticker)"
                                            class="h-8"
                                        >
                                            Remove
                                        </Button>
                                    </div>
                                </div>
                                
                                <div v-if="filteredTickers.length > 50" 
                                     class="text-center text-sm text-muted-foreground py-4">
                                    Showing first 50 results. Use search to narrow down options.
                                </div>
                                
                                <div v-if="filteredTickers.length === 0" 
                                     class="text-center py-8 text-muted-foreground">
                                    No tickers found for "{{ searchQuery }}"
                                </div>
                            </div>
                        </CardContent>
                    </Card>
                </div>
            </div>
        </div>
    </AppLayout>
</template>