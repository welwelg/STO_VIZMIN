import AppLogoIcon from '@/components/app-logo-icon';
import { cn } from '@/lib/utils';

type Props = {
    size?: 'sm' | 'lg';
    showIcon?: boolean;
};

export default function AppLogo({ size = 'sm', showIcon = true }: Props) {
    const isLarge = size === 'lg';

    return (
        <div className={cn('flex items-center', isLarge ? 'gap-3.5' : 'gap-2')}>
            {showIcon && (
                <AppLogoIcon
                    className={cn(
                        'shrink-0',
                        isLarge ? 'h-auto w-20' : 'size-8',
                    )}
                />
            )}
            <div className="grid text-left font-logo whitespace-nowrap">
                <span
                    className={cn(
                        'leading-none font-bold tracking-tight text-logo-ship',
                        isLarge ? 'text-3xl' : 'text-base',
                    )}
                >
                    STO VizMin
                </span>
                <span
                    className={cn(
                        'font-medium text-logo-tagline',
                        isLarge
                            ? 'mt-1 text-sm leading-tight'
                            : 'mt-0.5 text-[11px] leading-tight',
                    )}
                >
                    Shipment Monitoring
                </span>
            </div>
        </div>
    );
}
