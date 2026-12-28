import { AppContent } from '@/components/app-content';
import { AppShell } from '@/components/app-shell';
import { AppSidebar } from '@/components/app-sidebar';
import { AppSidebarHeader } from '@/components/app-sidebar-header';
import { PageSkeleton } from '@/components/page-skeleton';
import { useLoadingPage } from '@/hooks/use-loading-page';
import { cn } from '@/lib/utils';
import type { AppLayoutProps } from '@/types';

export default function AppSidebarLayout({
    children,
    breadcrumbs = [],
}: AppLayoutProps) {
    const loadingPath = useLoadingPage();

    return (
        <AppShell variant="sidebar">
            <AppSidebar />
            <AppContent variant="sidebar" className="min-w-0 overflow-x-clip">
                <AppSidebarHeader breadcrumbs={breadcrumbs} />
                <p role="status" className="sr-only">
                    {loadingPath && 'Loading the page'}
                </p>
                <div className="relative flex min-w-0 flex-1 flex-col">
                    {/* The old page stays, so its height and scroll do not change. */}
                    <div
                        className={cn(
                            'flex min-w-0 flex-1 flex-col',
                            loadingPath && 'invisible',
                        )}
                    >
                        {children}
                    </div>
                    {loadingPath && (
                        <div
                            aria-hidden="true"
                            className="absolute inset-0 overflow-clip"
                        >
                            <div className="sticky top-0 max-h-svh overflow-clip">
                                <PageSkeleton path={loadingPath} />
                            </div>
                        </div>
                    )}
                </div>
            </AppContent>
        </AppShell>
    );
}
