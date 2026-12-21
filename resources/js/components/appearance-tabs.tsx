import type { LucideIcon } from 'lucide-react';
import { Monitor, Moon, Sun } from 'lucide-react';
import type { HTMLAttributes } from 'react';
import type { Appearance } from '@/hooks/use-appearance';
import { useAppearance } from '@/hooks/use-appearance';
import { cn } from '@/lib/utils';
import { useLanguage } from '@/lib/language';

export default function AppearanceToggleTab({
    className = '',
    ...props
}: HTMLAttributes<HTMLDivElement>) {
    const { appearance, updateAppearance } = useAppearance();
    const { messages } = useLanguage();

    const tabs: { value: Appearance; icon: LucideIcon; label: string }[] = [
        { value: 'light', icon: Sun, label: messages.settings.light },
        { value: 'dark', icon: Moon, label: messages.settings.dark },
        { value: 'system', icon: Monitor, label: messages.settings.system },
    ];

    return (
        <div
            className={cn(
                'inline-flex flex-wrap gap-1 rounded-2xl bg-muted p-1.5',
                className,
            )}
            {...props}
        >
            {tabs.map(({ value, icon: Icon, label }) => (
                <button
                    key={value}
                    onClick={() => updateAppearance(value)}
                    className={cn(
                        'flex items-center rounded-xl px-3.5 py-2 transition-colors',
                        appearance === value
                            ? 'bg-card text-foreground shadow-sm'
                            : 'text-muted-foreground hover:bg-card/70 hover:text-foreground',
                    )}
                >
                    <Icon className="me-1.5 size-4" />
                    <span className="text-sm">{label}</span>
                </button>
            ))}
        </div>
    );
}
