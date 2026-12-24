import { Form, Head, Link } from '@inertiajs/react';
import { home } from '@/routes';
import { store as loginStore } from '@/routes/login';

export default function Login() {
    return (
        <div className="flex min-h-dvh items-center justify-center bg-slate-50 px-4 py-10 dark:bg-slate-950">
            <Head title="Admin sign in" />
            <div className="w-full max-w-sm space-y-6">
                <div className="space-y-1 text-center">
                    <Link
                        href={home.url()}
                        className="inline-flex min-h-11 items-center text-sm font-semibold text-paani-600 hover:underline"
                    >
                        ← Paani Alert
                    </Link>
                    <h1 className="text-2xl font-semibold tracking-tight text-slate-900 dark:text-white">
                        Admin sign in
                    </h1>
                    <p className="text-sm text-slate-500 dark:text-slate-400">
                        For leak response staff. Residents do not need an
                        account.
                    </p>
                </div>

                <Form
                    {...loginStore.form()}
                    resetOnError={['password']}
                    className="space-y-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-xs dark:border-slate-800 dark:bg-slate-900"
                >
                    {({ errors, processing }) => (
                        <>
                            <div className="space-y-1.5">
                                <label
                                    htmlFor="email"
                                    className="text-sm font-medium text-slate-700 dark:text-slate-200"
                                >
                                    Email
                                </label>
                                <input
                                    id="email"
                                    type="email"
                                    name="email"
                                    required
                                    autoFocus
                                    autoComplete="username"
                                    className="w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-900 focus:border-paani-500 focus:ring-2 focus:ring-paani-200 focus:outline-none dark:border-slate-700 dark:bg-slate-950 dark:text-white"
                                />
                                {errors.email && (
                                    <p className="text-sm text-rose-600 dark:text-rose-400">
                                        {errors.email}
                                    </p>
                                )}
                            </div>

                            <div className="space-y-1.5">
                                <label
                                    htmlFor="password"
                                    className="text-sm font-medium text-slate-700 dark:text-slate-200"
                                >
                                    Password
                                </label>
                                <input
                                    id="password"
                                    type="password"
                                    name="password"
                                    required
                                    autoComplete="current-password"
                                    className="w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-900 focus:border-paani-500 focus:ring-2 focus:ring-paani-200 focus:outline-none dark:border-slate-700 dark:bg-slate-950 dark:text-white"
                                />
                                {errors.password && (
                                    <p className="text-sm text-rose-600 dark:text-rose-400">
                                        {errors.password}
                                    </p>
                                )}
                            </div>

                            <button
                                type="submit"
                                disabled={processing}
                                className="w-full rounded-xl bg-paani-600 px-4 py-2.5 text-sm font-semibold text-white shadow-xs transition hover:bg-paani-700 disabled:opacity-60"
                            >
                                {processing ? 'Signing in…' : 'Sign in'}
                            </button>
                        </>
                    )}
                </Form>
            </div>
        </div>
    );
}
