import { Link, usePage } from '@inertiajs/react';
import {
    Compass,
    Heart,
    LayoutDashboard,
    MessageCircle,
    Settings,
    UserRound,
    UsersRound,
    ShieldCheck,
} from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import { useLanguage } from '@/lib/language';
import { show as memberProfile } from '@/routes/member-profile';
import { edit as settings } from '@/routes/profile';
import { index as adminDashboard } from '@/routes/admin';
import { index as adminUsers } from '@/routes/admin/users';
import { index as adminIdentityVerifications } from '@/routes/admin/identity-verifications';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { dashboard } from '@/routes';
import { index as discovery } from '@/routes/discovery';
import { index as interests } from '@/routes/interests';
import { index as family } from '@/routes/family';
import { page as messagingPage } from '@/routes/messaging';
import { index as identityVerifications } from '@/routes/identity-verifications';
import type { NavItem } from '@/types';

export function AppSidebar() {
    const { messages, direction } = useLanguage();
    const { auth } = usePage().props;
    const { navigation, common } = messages;
    const isAdmin = auth.user?.role === 'admin';
    const mainNavItems: NavItem[] = isAdmin
        ? [
              {
                  title: messages.admin.dashboard,
                  href: adminDashboard(),
                  icon: LayoutDashboard,
              },
              {
                  title: messages.admin.userManagement,
                  href: adminUsers(),
                  icon: UsersRound,
              },
              {
                  title: messages.admin.identityVerifications,
                  href: adminIdentityVerifications(),
                  icon: ShieldCheck,
              },
              {
                  title: navigation.settings,
                  href: settings(),
                  icon: Settings,
              },
          ]
        : [
              {
                  title: navigation.dashboard,
                  href: dashboard(),
                  icon: LayoutDashboard,
              },
              {
                  title: navigation.profile,
                  href: memberProfile(),
                  icon: UserRound,
              },
              {
                  title: navigation.discovery,
                  href: discovery(),
                  icon: Compass,
              },
              {
                  title: navigation.interests,
                  href: interests(),
                  icon: Heart,
              },
              {
                  title: navigation.family,
                  href: family(),
                  icon: UsersRound,
              },
              {
                  title: navigation.messaging,
                  href: messagingPage(),
                  icon: MessageCircle,
              },
              {
                  title: navigation.identityVerification,
                  href: identityVerifications(),
                  icon: ShieldCheck,
              },
              { title: navigation.settings, href: settings(), icon: Settings },
          ];
    const homeHref = isAdmin ? adminDashboard() : dashboard();

    return (
        <Sidebar
            side={direction === 'rtl' ? 'right' : 'left'}
            collapsible="icon"
            variant="inset"
            className="border-e border-sidebar-border/70"
        >
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href={homeHref} prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                <NavMain
                    items={mainNavItems}
                    groupLabel={
                        isAdmin ? messages.admin.title : navigation.brand
                    }
                    comingSoon={common.comingSoon}
                    direction={direction}
                />
            </SidebarContent>

            <SidebarFooter>
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
