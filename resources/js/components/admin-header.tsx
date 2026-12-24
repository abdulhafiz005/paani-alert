import { Link, usePage } from '@inertiajs/react';
import { home, logout } from '@/routes';
import { index as adminLeaks } from '@/routes/admin/leaks';
import { index as adminTankers } from '@/routes/admin/tankers';

interface AdminHeaderProps {
    active: 'leaks' | 'tankers';
}

export default function AdminHeader({ active }: AdminHeaderProps) {
    const { auth } = usePage().props;

    const links = [
        { key: 'leaks' as const, href: adminLeaks.url(), label: 'Leaks' },
        { key: 'tankers' as const, href: adminTankers.url(), label: 'Tankers' },
    ];

    return (
        <header className="sticky top-0 z-[1100] border-b border-slate-200/80 bg-white/90 backdrop-blur dark:border-slate-800 dark:bg-slate-900/90">
            <div className="mx-auto flex min-h-16 max-w-6xl flex-wrap items-center justify-between gap-x-3 gap-y-1 px-4 py-1">
                <div className="min-w-0 leading-tight">
                    <Link
                        href={home.url()}
                        className="text-base font-semibold tracking-tight text-slate-900 dark:text-white"
                    >
                        Paani Alert
                    </Link>
                    <div className="truncate text-xs font-medium text-slate-500 dark:text-slate-400">
                        Admin · {auth.user?.name}
                    </div>
                </div>
                <nav
                    className="flex items-center gap-1"
                    aria-label="Admin navigation"
                >
                    {links.map((link) => (
                        <Link
                            key={link.key}
                            href={link.href}
                            aria-current={
                                active === link.key ? 'page' : undefined
                            }
                            className={`inline-flex min-h-11 items-center rounded-lg px-3 text-sm font-medium ${
                                active === link.key
                                    ? 'bg-paani-50 text-paani-700 dark:bg-paani-900/50 dark:text-paani-100'
                                    : 'text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800'
                            }`}
                        >
                            {link.label}
                        </Link>
                    ))}
                    <Link
                        href={logout.url()}
                        method="post"
                        as="button"
                        className="min-h-11 shrink-0 rounded-lg border border-slate-300 px-3 text-sm font-medium text-slate-700 hover:bg-slate-100 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800"
                    >
                        Log out
                    </Link>
                </nav>
            </div>
        </header>
    );
}
