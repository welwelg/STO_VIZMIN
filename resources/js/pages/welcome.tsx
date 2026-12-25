import { Head, Link, usePage } from '@inertiajs/react';
import { Check } from 'lucide-react';
import AppLogo from '@/components/app-logo';
import Logo3D from '@/components/logo-3d';
import ShipVoyage from '@/components/welcome/ship-voyage';
import { dashboard, login } from '@/routes';

const features = [
    'Each container and the STOs inside it',
    'The daily dispatch plan of the warehouse',
    'Vessel, arrival and delivery dates',
    'The monthly report by plant and destination',
];

export default function Welcome() {
    const { auth } = usePage().props;

    return (
        <>
            <Head title="Welcome" />
            <ShipVoyage>
                <header className="absolute inset-x-0 top-0 flex items-center justify-between gap-4 p-6 text-sm lg:p-8">
                    <AppLogo />
                    <nav className="flex items-center justify-end gap-4">
                        {auth.user ? (
                            <Link
                                href={dashboard()}
                                className="inline-block rounded-sm border border-[#19140035] px-5 py-1.5 text-sm leading-normal text-[#1b1b18] hover:border-[#1915014a] dark:border-[#3E3E3A] dark:text-[#EDEDEC] dark:hover:border-[#62605b]"
                            >
                                Dashboard
                            </Link>
                        ) : (
                            <>
                                <Link
                                    href={login()}
                                    className="inline-block rounded-sm border border-transparent px-5 py-1.5 text-sm leading-normal text-[#1b1b18] hover:border-[#19140035] dark:text-[#EDEDEC] dark:hover:border-[#3E3E3A]"
                                >
                                    Log in
                                </Link>
                            </>
                        )}
                    </nav>
                </header>
            </ShipVoyage>
            <div className="flex min-h-screen flex-col items-center bg-[#FDFDFC] p-6 text-[#1b1b18] lg:justify-center lg:p-8 dark:bg-[#0a0a0a]">
                <div className="flex w-full items-center justify-center opacity-100 transition-opacity duration-750 lg:grow starting:opacity-0">
                    <main className="flex w-full max-w-[335px] flex-col-reverse lg:max-w-4xl lg:flex-row">
                        <div className="flex-1 rounded-br-lg rounded-bl-lg bg-white p-6 pb-12 text-[13px] leading-[20px] shadow-[inset_0px_0px_0px_1px_rgba(26,26,0,0.16)] lg:rounded-tl-lg lg:rounded-br-none lg:p-20 dark:bg-[#161615] dark:text-[#EDEDEC] dark:shadow-[inset_0px_0px_0px_1px_#fffaed2d]">
                            <h1 className="mb-1 font-medium">
                                STO monitoring for VizMin
                            </h1>
                            <p className="mb-4 text-[#706f6c] lg:mb-6 dark:text-[#A1A09A]">
                                From the plants in Luzon to the branches in
                                Cebu, Iloilo and Cagayan.
                            </p>
                            <ul className="mb-6 grid gap-2">
                                {features.map((feature) => (
                                    <li key={feature} className="flex gap-3">
                                        <Check
                                            aria-hidden="true"
                                            className="mt-0.5 size-4 shrink-0 text-green-700 dark:text-green-400"
                                        />
                                        {feature}
                                    </li>
                                ))}
                            </ul>
                            <Link
                                href={auth.user ? dashboard() : login()}
                                className="inline-block rounded-sm border border-black bg-[#1b1b18] px-5 py-1.5 text-sm leading-normal text-white hover:border-black hover:bg-black dark:border-[#eeeeec] dark:bg-[#eeeeec] dark:text-[#1C1C1A] dark:hover:border-white dark:hover:bg-white"
                            >
                                {auth.user ? 'Open the dashboard' : 'Log in'}
                            </Link>
                        </div>
                        <div className="relative -mb-px flex w-full shrink-0 flex-col items-center justify-center gap-4 overflow-hidden rounded-t-lg bg-white px-6 py-16 lg:mb-0 lg:-ml-px lg:w-[438px] lg:rounded-t-none lg:rounded-r-lg dark:bg-[#14532d]">
                            <Logo3D />
                            <AppLogo size="lg" showIcon={false} />
                            <div className="absolute inset-0 rounded-t-lg shadow-[inset_0px_0px_0px_1px_rgba(26,26,0,0.16)] lg:rounded-t-none lg:rounded-r-lg dark:shadow-[inset_0px_0px_0px_1px_#fffaed2d]"></div>
                        </div>
                    </main>
                </div>
                <div className="hidden h-14.5 lg:block"></div>
            </div>
        </>
    );
}
