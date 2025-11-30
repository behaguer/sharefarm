<script setup lang="ts">
import { onMounted, ref, computed } from 'vue'
import { Head } from '@inertiajs/vue3'
import AppLayout from '@/layouts/AppLayout.vue'
import { Button } from '@/components/ui/button'
import { Badge } from '@/components/ui/badge'
import { Avatar, AvatarFallback } from '@/components/ui/avatar'
import { TrendingUp, Trophy, Medal, Award, DollarSign, PieChart, Users } from 'lucide-vue-next'
import axios from 'axios'
import { type BreadcrumbItem } from '@/types'
import { leaderboard as leaderboardRoute } from '@/routes'

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Leaderboard',
        href: leaderboardRoute().url,
    },
]

interface Position {
    ticker: string
    name: string
    quantity: number
    current_price: number
    market_value_usd: number
    currency: string
}

interface LeaderboardEntry {
    user_id: number
    name: string
    email: string
    portfolio_value_usd: number
    total_shares: number
    total_positions: number
    positions: Position[]
    rank: number
    is_top_three: boolean
    is_current_user: boolean
}

interface LeaderboardData {
    leaderboard: LeaderboardEntry[]
    total_users: number
    updated_at: string
}

const leaderboardData = ref<LeaderboardData | null>(null)
const loading = ref(false)
const error = ref<string | null>(null)

const topThree = computed(() => {
    if (!leaderboardData.value) return []
    return leaderboardData.value.leaderboard.slice(0, 3)
})

const remainingUsers = computed(() => {
    if (!leaderboardData.value) return []
    return leaderboardData.value.leaderboard.slice(3)
})

const currentUserRank = computed(() => {
    if (!leaderboardData.value) return null
    const currentUser = leaderboardData.value.leaderboard.find(entry => entry.is_current_user)
    return currentUser ? currentUser.rank : null
})

function getRankIcon(rank: number) {
    switch (rank) {
        case 1: return Trophy
        case 2: return Medal
        case 3: return Award
        default: return PieChart
    }
}

function getRankColor(rank: number) {
    switch (rank) {
        case 1: return 'text-yellow-600'
        case 2: return 'text-gray-500'
        case 3: return 'text-amber-600'
        default: return 'text-blue-600'
    }
}

function getUserInitials(name: string): string {
    return name.split(' ').map(n => n[0]).join('').toUpperCase().slice(0, 2)
}

function formatCurrency(amount: number): string {
    return new Intl.NumberFormat('en-US', {
        style: 'currency',
        currency: 'USD',
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    }).format(amount)
}

function formatNumber(num: number): string {
    return new Intl.NumberFormat('en-US').format(num)
}

async function fetchLeaderboard() {
    try {
        loading.value = true
        error.value = null

        const response = await axios.get('/api/leaderboard')
        
        if (response.data) {
            leaderboardData.value = response.data
        }
    } catch (err) {
        console.error('Error fetching leaderboard:', err)
        error.value = 'Failed to load leaderboard data'
    } finally {
        loading.value = false
    }
}

onMounted(() => {
    fetchLeaderboard()
})
</script>

<template>
    <Head title="Leaderboard" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <!-- Header -->
        <div class="flex h-full flex-1 flex-col gap-4 overflow-x-auto rounded-xl p-4">
            <div class="mb-2">
                <div class="flex items-center justify-between">
                    <div>
                        <h1 class="text-3xl font-bold text-gray-900 dark:text-gray-100">Portfolio Leaderboard</h1>
                        <p class="mt-2 text-gray-600 dark:text-gray-400">
                            Top investors ranked by portfolio value
                        </p>
                    </div>
                    <div v-if="leaderboardData" class="text-right">
                        <div class="flex items-center gap-2 text-sm text-gray-500 dark:text-gray-400">
                            <Users class="h-4 w-4" />
                            {{ leaderboardData.total_users }} active investors
                        </div>
                        <div class="text-xs text-gray-400 dark:text-gray-500">
                            Updated {{ new Date(leaderboardData.updated_at).toLocaleString() }}
                        </div>
                    </div>
                </div>
            </div>

        <!-- Loading State -->
        <div v-if="loading" class="flex h-64 items-center justify-center">
            <div class="text-center">
                <div class="animate-spin rounded-full h-8 w-8 border-b-2 border-gray-900 dark:border-gray-100 mx-auto mb-4"></div>
                <p class="text-gray-600 dark:text-gray-400">Loading leaderboard...</p>
            </div>
        </div>

        <!-- Error State -->
        <div v-else-if="error" class="flex h-64 items-center justify-center">
            <div class="text-center">
                <p class="text-red-600 dark:text-red-400 mb-4">{{ error }}</p>
                <Button @click="fetchLeaderboard" variant="outline">
                    Try Again
                </Button>
            </div>
        </div>

            <!-- Leaderboard Content -->
            <div v-if="leaderboardData" class="space-y-6">
                <!-- Leading Investor + All Investors Table -->
                <div class="grid lg:grid-cols-5 gap-6">
                    <!-- Leading Investor (Left Column) -->
                    <div v-if="topThree.length > 0" class="lg:col-span-2">
                        <div class="relative overflow-hidden rounded-xl border border-sidebar-border/70 dark:border-sidebar-border bg-white dark:bg-gray-800 p-6">
                            <!-- Leading Investor Card -->
                            <div class="text-center">
                                <!-- Crown Icon -->
                                <div class="mb-4">
                                    <Trophy class="h-16 w-16 mx-auto text-yellow-600" />
                                </div>
                                <!-- Leading Investor Title -->
                                <div class="mb-4">
                                    <h2 class="text-xl font-bold text-yellow-600 dark:text-yellow-500">👑 Leading Investor</h2>
                                </div>

                                <!-- User Info -->
                                <div class="mb-6">
                                    <Avatar class="h-20 w-20 mx-auto mb-3">
                                        <AvatarFallback class="text-xl font-semibold">
                                            {{ getUserInitials(leaderboardData.leaderboard[0].name) }}
                                        </AvatarFallback>
                                    </Avatar>
                                    <h3 class="text-2xl font-bold text-gray-900 dark:text-gray-100">
                                        {{ leaderboardData.leaderboard[0].is_current_user ? 'You' : leaderboardData.leaderboard[0].name }}
                                    </h3>
                                    <Badge v-if="leaderboardData.leaderboard[0].is_current_user" variant="secondary" class="mt-2">
                                        Your Portfolio
                                    </Badge>
                                </div>

                                <!-- Portfolio Value -->
                                <div class="mb-6">
                                    <div class="text-4xl font-bold text-green-600 dark:text-green-500">
                                        {{ formatCurrency(leaderboardData.leaderboard[0].portfolio_value_usd) }}
                                    </div>
                                    <div class="text-sm text-gray-500 dark:text-gray-400">Portfolio Value</div>
                                </div>

                                <!-- Stats -->
                                <div class="grid grid-cols-2 gap-4 text-center mb-6">
                                    <div>
                                        <div class="text-2xl font-bold text-gray-900 dark:text-gray-100">
                                            {{ leaderboardData.leaderboard[0].total_positions }}
                                        </div>
                                        <div class="text-sm text-gray-500 dark:text-gray-400">Positions</div>
                                    </div>
                                    <div>
                                        <div class="text-2xl font-bold text-gray-900 dark:text-gray-100">
                                            {{ formatNumber(leaderboardData.leaderboard[0].total_shares) }}
                                        </div>
                                        <div class="text-sm text-gray-500 dark:text-gray-400">Shares</div>
                                    </div>
                                </div>

                                <!-- Top Holdings -->
                                <div class="pt-4 border-t border-gray-200 dark:border-gray-700">
                                    <div class="text-sm text-gray-500 dark:text-gray-400 mb-3 font-medium">Top Holdings</div>
                                    <div class="flex flex-wrap justify-center gap-2">
                                        <Badge 
                                            v-for="position in leaderboardData.leaderboard[0].positions.slice(0, 5)" 
                                            :key="position.ticker"
                                            variant="outline"
                                            class="text-sm"
                                        >
                                            {{ position.ticker }}
                                        </Badge>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- All Investors Table (Right Column) -->
                    <div class="lg:col-span-3">
                        <div class="relative overflow-hidden rounded-xl border border-sidebar-border/70 dark:border-sidebar-border bg-white dark:bg-gray-800">
                            <div class="p-6">
                                <h3 class="text-lg font-semibold text-gray-900 dark:text-gray-100 mb-4">
                                    All Investors
                                </h3>
                                
                                <div class="overflow-x-auto">
                                    <table class="min-w-full">
                                        <thead>
                                            <tr class="border-b border-gray-200 dark:border-gray-700">
                                                <th class="text-left py-3 px-4 text-sm font-medium text-gray-500 dark:text-gray-400">Rank</th>
                                                <th class="text-left py-3 px-4 text-sm font-medium text-gray-500 dark:text-gray-400">Investor</th>
                                                <th class="text-right py-3 px-4 text-sm font-medium text-gray-500 dark:text-gray-400">Portfolio Value</th>
                                                <th class="text-right py-3 px-4 text-sm font-medium text-gray-500 dark:text-gray-400">Positions</th>
                                                <th class="text-right py-3 px-4 text-sm font-medium text-gray-500 dark:text-gray-400">Shares</th>
                                                <th class="text-left py-3 px-4 text-sm font-medium text-gray-500 dark:text-gray-400">Holdings</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <tr 
                                                v-for="entry in leaderboardData.leaderboard" 
                                                :key="entry.user_id"
                                                class="border-b border-gray-100 dark:border-gray-800 hover:bg-gray-50 dark:hover:bg-gray-750"
                                                :class="entry.is_current_user ? 'bg-blue-50 dark:bg-blue-900/20' : ''"
                                            >
                                                <!-- Rank -->
                                                <td class="py-3 px-4">
                                                    <div class="flex items-center">
                                                        <div 
                                                            class="flex items-center justify-center w-8 h-8 rounded-full text-sm font-semibold"
                                                            :class="[
                                                                entry.rank === 1 ? 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900/30 dark:text-yellow-400' : '',
                                                                entry.rank === 2 ? 'bg-gray-100 text-gray-800 dark:bg-gray-700 dark:text-gray-300' : '',
                                                                entry.rank === 3 ? 'bg-amber-100 text-amber-800 dark:bg-amber-900/30 dark:text-amber-400' : '',
                                                                entry.rank > 3 ? 'bg-blue-100 text-blue-800 dark:bg-blue-900/30 dark:text-blue-400' : ''
                                                            ]"
                                                        >
                                                            {{ entry.rank }}
                                                        </div>
                                                        <Trophy v-if="entry.rank === 1" class="h-4 w-4 ml-2 text-yellow-600" />
                                                        <Medal v-else-if="entry.rank === 2" class="h-4 w-4 ml-2 text-gray-500" />
                                                        <Award v-else-if="entry.rank === 3" class="h-4 w-4 ml-2 text-amber-600" />
                                                    </div>
                                                </td>
                                                
                                                <!-- Investor -->
                                                <td class="py-3 px-4">
                                                    <div class="flex items-center space-x-3">
                                                        <Avatar class="h-8 w-8">
                                                            <AvatarFallback class="text-xs">
                                                                {{ getUserInitials(entry.name) }}
                                                            </AvatarFallback>
                                                        </Avatar>
                                                        <div>
                                                            <div class="font-medium text-gray-900 dark:text-gray-100">
                                                                {{ entry.is_current_user ? 'You' : entry.name }}
                                                            </div>
                                                            <Badge v-if="entry.is_current_user" variant="secondary" class="text-xs mt-1">
                                                                Your Portfolio
                                                            </Badge>
                                                        </div>
                                                    </div>
                                                </td>
                                                
                                                <!-- Portfolio Value -->
                                                <td class="py-3 px-4 text-right">
                                                    <div class="font-semibold text-gray-900 dark:text-gray-100">
                                                        {{ formatCurrency(entry.portfolio_value_usd) }}
                                                    </div>
                                                </td>
                                                
                                                <!-- Positions -->
                                                <td class="py-3 px-4 text-right">
                                                    <span class="text-gray-600 dark:text-gray-400">
                                                        {{ entry.total_positions }}
                                                    </span>
                                                </td>
                                                
                                                <!-- Shares -->
                                                <td class="py-3 px-4 text-right">
                                                    <span class="text-gray-600 dark:text-gray-400">
                                                        {{ formatNumber(entry.total_shares) }}
                                                    </span>
                                                </td>
                                                
                                                <!-- Holdings -->
                                                <td class="py-3 px-4">
                                                    <div class="flex flex-wrap gap-1">
                                                        <Badge 
                                                            v-for="position in entry.positions.slice(0, 3)" 
                                                            :key="position.ticker"
                                                            variant="outline"
                                                            class="text-xs"
                                                        >
                                                            {{ position.ticker }}
                                                        </Badge>
                                                        <span v-if="entry.positions.length > 3" class="text-xs text-gray-400 ml-1">
                                                            +{{ entry.positions.length - 3 }}
                                                        </span>
                                                    </div>
                                                </td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Your Position Summary (if not in top 3) -->
                <div 
                    v-if="currentUserRank && currentUserRank > 3" 
                    class="relative overflow-hidden rounded-xl border border-blue-200 dark:border-blue-800 bg-blue-50 dark:bg-blue-900/20 p-6"
                >
                    <div class="flex items-center space-x-3">
                        <div class="flex items-center justify-center w-12 h-12 bg-blue-600 rounded-full">
                            <span class="text-white font-semibold">{{ currentUserRank }}</span>
                        </div>
                        <div>
                            <h4 class="text-lg font-semibold text-gray-900 dark:text-gray-100">Your Current Position</h4>
                            <p class="text-blue-700 dark:text-blue-300">
                                You're ranked #{{ currentUserRank }} out of {{ leaderboardData.total_users }} investors
                            </p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>