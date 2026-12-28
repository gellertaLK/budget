import { Link, usePage } from '@inertiajs/react';
import { Landmark, ListOrdered, Route, Tags, Users } from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    useSidebar,
} from '@/components/ui/sidebar';
import { index as transactionsIndex } from '@/routes/transactions';
import { index as banksIndex } from '@/routes/banks';
import { index as categoriesIndex } from '@/routes/admin/categories';
import { index as rulesIndex } from '@/routes/admin/rules';
import { index as usersIndex } from '@/routes/admin/users';
import type { NavItem } from '@/types';

const mainNavItems: NavItem[] = [
    {
        title: 'Tételek',
        href: transactionsIndex(),
        icon: ListOrdered,
    },
    {
        title: 'Bankok',
        href: banksIndex(),
        icon: Landmark,
    },
];

const adminNavItems: NavItem[] = [
    {
        title: 'Felhasználók',
        href: usersIndex(),
        icon: Users,
    },
    {
        title: 'Kategóriák',
        href: categoriesIndex(),
        icon: Tags,
    },
    {
        title: 'Szabályok',
        href: rulesIndex(),
        icon: Route,
    },
];

export function AppSidebar() {
    const { auth } = usePage().props;
    const { isMobile, setOpenMobile } = useSidebar();

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link
                                href={transactionsIndex()}
                                prefetch
                                onClick={() => isMobile && setOpenMobile(false)}
                            >
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                <NavMain items={mainNavItems} />
                {auth.user?.is_admin && adminNavItems.length > 0 && (
                    <NavMain items={adminNavItems} label="Admin" />
                )}
            </SidebarContent>

            <SidebarFooter>
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
