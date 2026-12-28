import { Moon, Sun } from 'lucide-react';
import type { MouseEvent } from 'react';
import { Button } from '@/components/ui/button';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { useAppearance } from '@/hooks/use-appearance';

/** Switches between light and dark. Settings also has the one of the device. */
export function ThemeToggle() {
    const { updateAppearance } = useAppearance();

    // The page itself knows best, because the device can change it too.
    const toggle = ({ currentTarget }: MouseEvent<HTMLButtonElement>) =>
        updateAppearance(
            document.documentElement.classList.contains('dark')
                ? 'light'
                : 'dark',
            currentTarget,
        );

    return (
        <Tooltip>
            <TooltipTrigger asChild>
                <Button variant="ghost" size="icon" onClick={toggle}>
                    <Moon className="dark:hidden" />
                    <Sun className="hidden dark:block" />
                    <span className="sr-only dark:hidden">
                        Switch to dark mode
                    </span>
                    <span className="sr-only hidden dark:block">
                        Switch to light mode
                    </span>
                </Button>
            </TooltipTrigger>
            <TooltipContent>
                <span className="dark:hidden">Dark mode</span>
                <span className="hidden dark:inline">Light mode</span>
            </TooltipContent>
        </Tooltip>
    );
}
