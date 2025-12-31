<script setup lang="ts">
import NavFooter from '@/components/NavFooter.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { dashboard, stockPicks, distribution, leaderboard, buyOrders, exchangeRates, analysis } from '@/routes';
import { type NavItem } from '@/types';
import { Link } from '@inertiajs/vue3';
import { BookOpen, Folder, LayoutGrid, TrendingUp, PieChart, Trophy, Receipt, Globe, BarChart3 } from 'lucide-vue-next';
import AppLogo from './AppLogo.vue';

const platformItems: NavItem[] = [
    {
        title: 'Leaderboard',
        href: leaderboard(),
        icon: Trophy,
    },
    {
        title: 'Dashboard',
        href: dashboard(),
        icon: LayoutGrid,
    },
    {
        title: 'Analysis',
        href: analysis(),
        icon: BarChart3,
    },
    {
        title: 'Exchange Rates',
        href: exchangeRates(),
        icon: Globe,
    },
        {
        title: 'Buy Orders',
        href: buyOrders(),
        icon: Receipt,
    },
    // {
    //     title: 'Research',
    //     href: dashboard(),
    //     icon: LayoutGrid,
    // },
    // {
    //     title: 'Ai Comparison',
    //     href: dashboard(),
    //     icon: LayoutGrid,
    // }
];

const setupItems: NavItem[] = [
    {
        title: 'Stock Picks',
        href: stockPicks(),
        icon: TrendingUp,
    },
    {
        title: 'Distribution',
        href: distribution(),
        icon: PieChart,
    },
];

const footerNavItems: NavItem[] = [
    // {
    //     title: 'Documentation',
    //     href: 'https://laravel.com/docs/starter-kits#vue',
    //     icon: BookOpen,
    // },
];
</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child>
                        <Link :href="dashboard()">
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent>
            <NavMain :platformItems="platformItems" :setupItems="setupItems"/>
        </SidebarContent>

        <SidebarFooter>
            <NavFooter :items="footerNavItems" />
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
