import React, { useEffect, useState } from 'react';
import { AppLayout } from '../../Layouts/AppLayout';
import { Head, Link } from '@inertiajs/react';
import { PaymentMarks } from '../../Components/PaymentMarks';
import { Check, Download, X } from 'lucide-react';

interface ReturnProps {
    reference: string;
}

interface PaymentStatus {
    transactionRef: string;
    status: 'pending' | 'processed' | 'process_failed';
    type: string;
    planTitle: string;
    amountCents: number;
    currency: string;
    customerEmail: string;
    completedAt: string | null;
    orderReference: string | null;
}

export default function Return({ reference }: ReturnProps) {
    const [statusData, setStatusData] = useState<PaymentStatus | null>(null);
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState<string | null>(null);

    const fetchStatus = async () => {
        if (!reference) {
            setError('This link has no payment reference. Open your dashboard to see your courses.');
            setLoading(false);
            return;
        }
        try {
            const res = await fetch(`/api/payments/orders/${encodeURIComponent(reference)}/status`);
            if (res.ok) {
                const data: PaymentStatus = await res.json();
                setStatusData(data);
                setError(null);
            } else {
                setError('We can’t find this payment yet. If you’ve just paid, give it a minute.');
            }
        } catch {
            setError('We couldn’t check the payment status. Check your connection, and we’ll keep trying.');
        } finally {
            setLoading(false);
        }
    };

    useEffect(() => {
        fetchStatus();
        const interval = setInterval(() => {
            if (!statusData || statusData.status === 'pending') {
                fetchStatus();
            }
        }, 2000);

        return () => clearInterval(interval);
    }, [reference, statusData?.status]);

    const isProcessed = statusData?.status === 'processed';
    const isFailed = statusData?.status === 'process_failed';

    const heading = isProcessed ? 'Payment received' : isFailed ? 'Payment didn’t go through' : 'Confirming your payment';
    const explanation = isProcessed
        ? statusData?.type === 'wallet_topup'
            ? 'Your balance has been topped up.'
            : 'Your purchase is ready, and the invoice is on its way to your email.'
        : isFailed
          ? 'The bank declined the payment or it was cancelled. You can try again with the same card or a different one.'
          : 'This usually takes a few seconds. Keep this page open, it updates by itself.';

    const receiptRows = statusData
        ? [
              { label: 'Purchase', value: statusData.planTitle },
              { label: 'Email', value: statusData.customerEmail },
              {
                  label: 'Paid on',
                  value: statusData.completedAt
                      ? new Date(statusData.completedAt).toLocaleString('en-GB', { dateStyle: 'long', timeStyle: 'short' })
                      : null,
              },
              { label: 'Reference', value: statusData.transactionRef },
          ].filter((row) => row.value)
        : [];

    return (
        <AppLayout title="Payment Confirmation">
            <Head title="Payment Confirmation | NexusEd" />

            <div className="mx-auto max-w-xl px-4 py-12 sm:px-6 sm:py-16">
                <div className="overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-xl shadow-slate-900/5">
                    <div className="bg-slate-950 px-6 py-8 text-white sm:px-10 sm:py-10" aria-live="polite">
                        {isProcessed ? (
                            <span className="flex size-12 items-center justify-center rounded-full bg-emerald-500 text-slate-950">
                                <Check className="size-6" strokeWidth={3} />
                            </span>
                        ) : isFailed ? (
                            <span className="flex size-12 items-center justify-center rounded-full bg-rose-500 text-white">
                                <X className="size-6" strokeWidth={3} />
                            </span>
                        ) : (
                            <span className="block size-12 animate-spin rounded-full border-4 border-white/15 border-t-emerald-400" />
                        )}

                        <h1 className="mt-5 text-2xl font-bold tracking-tight sm:text-3xl">{heading}</h1>
                        <p className="mt-2 text-sm leading-relaxed text-slate-300">{explanation}</p>
                    </div>

                    <div className="space-y-6 px-6 py-6 sm:px-10 sm:py-8">
                        {statusData && (
                            <dl className="text-sm">
                                <div className="flex items-baseline justify-between gap-6 border-b border-slate-200 pb-4">
                                    <dt className="font-semibold text-slate-900">{isProcessed ? 'Paid' : 'Amount'}</dt>
                                    <dd className="text-2xl font-bold tracking-tight text-slate-950 tabular-nums">
                                        {new Intl.NumberFormat('en-IE', {
                                            style: 'currency',
                                            currency: statusData.currency,
                                        }).format(statusData.amountCents / 100)}
                                    </dd>
                                </div>
                                {receiptRows.map((row) => (
                                    <div key={row.label} className="flex justify-between gap-6 pt-3">
                                        <dt className="shrink-0 text-slate-600">{row.label}</dt>
                                        <dd className="text-right font-medium break-words text-slate-900 [overflow-wrap:anywhere]">
                                            {row.value}
                                        </dd>
                                    </div>
                                ))}
                            </dl>
                        )}

                        {error && !loading && (
                            <div role="alert" className="rounded-xl bg-amber-50 p-4 text-sm text-amber-900">
                                {error}
                            </div>
                        )}

                        <div className="flex flex-col gap-2.5 sm:flex-row">
                            <Link
                                href={isFailed ? '/courses' : '/dashboard'}
                                className="inline-flex h-12 shrink-0 items-center justify-center sm:flex-1 rounded-xl bg-emerald-700 px-5 text-sm font-semibold text-white transition-colors hover:bg-emerald-800"
                            >
                                {isFailed ? 'Back to courses' : 'Go to my dashboard'}
                            </Link>
                            {isProcessed && (
                                <a
                                    href={`/api/payments/orders/${encodeURIComponent(reference)}/invoice`}
                                    target="_blank"
                                    rel="noreferrer"
                                    className="inline-flex h-12 shrink-0 items-center justify-center sm:flex-1 gap-2 rounded-xl border border-slate-300 px-5 text-sm font-semibold text-slate-900 transition-colors hover:bg-slate-50"
                                >
                                    <Download className="size-4" />
                                    Download invoice
                                </a>
                            )}
                        </div>

                        {isFailed && (
                            <div className="flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 pt-5 text-sm text-slate-600">
                                <span>You can pay with</span>
                                <PaymentMarks brands={['visa', 'mastercard', 'apple-pay', 'google-pay']} />
                            </div>
                        )}
                    </div>
                </div>
            </div>
        </AppLayout>
    );
}
