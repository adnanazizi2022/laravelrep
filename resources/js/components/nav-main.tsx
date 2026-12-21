import { Link } from '@inertiajs/react';
import {
    SidebarGroup,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/hooks/use-current-url';
import type { Direction } from '@/lib/language';
import type { NavItem } from '@/types';

export function NavMain({
    items,
    groupLabel,
    comingSoon,
    direction,
}: {
    items: NavItem[];
    groupLabel: string;
    comingSoon: string;
    direction: Direction;
}) {
    const { isCurrentUrl } = useCurrentUrl();

    return (
        <SidebarGroup className="px-2 py-0">
            <SidebarGroupLabel>{groupLabel}</SidebarGroupLabel>
            <SidebarMenu>
                {items.map((item) => (
                    <SidebarMenuItem key={item.title}>
                        {item.disabled ? (
                            <SidebarMenuButton
                                disabled
                                aria-label={`${item.title}, ${comingSoon}`}
                                tooltip={{
                                    children: `${item.title} — ${comingSoon}`,
                                    side:
                                        direction === 'rtl' ? 'left' : 'right',
                                }}
                            >
                                {item.icon && <item.icon />}
                                <span>{item.title}</span>
                            </SidebarMenuButton>
                        ) : (
                            <SidebarMenuButton
                                asChild
                                isActive={isCurrentUrl(item.href)}
                                tooltip={{
                                    children: item.title,
                                    side:
                                        direction === 'rtl' ? 'left' : 'right',
                                }}
                            >
                                <Link href={item.href} prefetch>
                                    {item.icon && <item.icon />}
                                    <span>{item.title}</span>
                                </Link>
                            </SidebarMenuButton>
                        )}
                    </SidebarMenuItem>
                ))}
            </SidebarMenu>
        </SidebarGroup>
    );
}
