import React, { useEffect, useId, useLayoutEffect, useRef, useState } from 'react';
import { Link, usePage } from '@inertiajs/react';
import { Course, PageProps } from '../types';
import { CourseCover } from './CourseCover';
import { PaymentBrand, PaymentMarks } from './PaymentMarks';
import { AlertCircle, Check, Lock, X } from 'lucide-react';

type PurchaseType = 'b2c_course' | 'b2b_license';
type PaytechMethod = 'BASIC_CARD' | 'APPLEPAY' | 'GOOGLEPAY';

interface CheckoutModalProps {
    isOpen: boolean;
    onClose: () => void;
    course: Course;
    initialType?: PurchaseType;
}

const PURCHASE_TYPES: Array<{ id: PurchaseType; label: string }> = [
    { id: 'b2c_course', label: 'Just me' },
    { id: 'b2b_license', label: 'My team' },
];

const PAYMENT_METHODS: Array<{
    id: PaytechMethod;
    label: string;
    description: string;
    payWith: string;
    reassurance: string;
    brands: PaymentBrand[];
}> = [
    {
        id: 'BASIC_CARD',
        label: 'Card',
        description: 'Credit or debit',
        payWith: 'by card',
        reassurance: 'Card details go straight to Paytech, not to us.',
        brands: ['visa', 'mastercard'],
    },
    {
        id: 'APPLEPAY',
        label: 'Apple Pay',
        description: 'On your Apple device',
        payWith: 'with Apple Pay',
        reassurance: 'You’ll confirm the payment on Paytech’s secure page.',
        brands: ['apple-pay'],
    },
    {
        id: 'GOOGLEPAY',
        label: 'Google Pay',
        description: 'With your Google account',
        payWith: 'with Google Pay',
        reassurance: 'You’ll confirm the payment on Paytech’s secure page.',
        brands: ['google-pay'],
    },
];

const TEAM_DISCOUNT = 0.25;
const TEAM_PRICE_CAP = 2000;

const PAYMENT_PAGE_ERROR =
    'The payment page didn’t open, so you haven’t been charged. Try again, or choose another payment method.';
const SESSION_ERROR = 'Your session has expired. Log in again to finish your purchase.';

const euroFormatter = new Intl.NumberFormat('en-IE', { style: 'currency', currency: 'EUR' });

function formatEuro(amount: number): string {
    return euroFormatter.format(amount);
}

/**
 * The dialog mounts on every opening, so it always starts from the purchase type that was clicked.
 */
export function CheckoutModal({ isOpen, ...dialogProps }: CheckoutModalProps) {
    return isOpen ? <CheckoutDialog {...dialogProps} /> : null;
}

function CheckoutDialog({ onClose, course, initialType = 'b2c_course' }: Omit<CheckoutModalProps, 'isOpen'>) {
    const { auth } = usePage<PageProps>().props;
    const fieldId = useId();
    const dialogRef = useRef<HTMLDialogElement>(null);
    const requestRef = useRef<AbortController | null>(null);

    const [purchaseType, setPurchaseType] = useState<PurchaseType>(initialType);
    const [paymentMethod, setPaymentMethod] = useState<PaytechMethod>('BASIC_CARD');
    const [seats, setSeats] = useState<number>(10);
    const [isLoading, setIsLoading] = useState<boolean>(false);
    const [errorMessage, setErrorMessage] = useState<string | null>(null);

    useLayoutEffect(() => {
        const dialog = dialogRef.current;
        const root = document.documentElement;
        const { overflow, scrollbarGutter } = root.style;

        dialog?.showModal();
        root.style.scrollbarGutter = 'stable';
        root.style.overflow = 'hidden';

        return () => {
            requestRef.current?.abort();
            dialog?.close();
            root.style.overflow = overflow;
            root.style.scrollbarGutter = scrollbarGutter;
        };
    }, []);

    // Browser "Back" from the payment page can restore this page as it was left, mid-redirect.
    useEffect(() => {
        const handlePageShow = (event: PageTransitionEvent) => {
            if (event.persisted) {
                setIsLoading(false);
            }
        };

        window.addEventListener('pageshow', handlePageShow);

        return () => window.removeEventListener('pageshow', handlePageShow);
    }, []);

    const basePrice = Number(course.price) || 49.0;
    const isB2B = purchaseType === 'b2b_license';
    const needsCompanyAccount = isB2B && !!auth.user && !auth.user.company_id;
    const selectedMethod = PAYMENT_METHODS.find((method) => method.id === paymentMethod) ?? PAYMENT_METHODS[0];

    const listPrice = isB2B ? basePrice * seats : basePrice;
    const discountedPrice = isB2B ? Math.round(listPrice * (1 - TEAM_DISCOUNT) * 100) / 100 : listPrice;
    const totalPrice = isB2B ? Math.min(TEAM_PRICE_CAP, discountedPrice) : discountedPrice;

    const lessonsCount =
        course.lessons_count ?? course.modules?.reduce((count, module) => count + (module.lessons?.length || 0), 0) ?? 0;
    const included = [
        lessonsCount > 0
            ? `${lessonsCount} ${lessonsCount === 1 ? 'lesson' : 'lessons'}, about ${course.estimated_hours} hours`
            : `About ${course.estimated_hours} hours of learning`,
        isB2B ? 'Progress analytics for your whole team' : 'Lifetime access',
        isB2B ? 'Seat invitations and Peppol UBL 2.1 e-invoices' : 'Certificate when you finish',
    ];

    const handleCheckout = async (e: React.FormEvent) => {
        e.preventDefault();
        if (!auth.user || needsCompanyAccount) {
            return;
        }

        setIsLoading(true);
        setErrorMessage(null);

        const request = new AbortController();
        requestRef.current = request;

        try {
            const res = await fetch('/checkout', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement)?.content || '',
                },
                body: JSON.stringify({
                    course_id: course.id,
                    type: purchaseType,
                    gateway: 'paytech',
                    payment_method: paymentMethod,
                    seats: isB2B ? seats : undefined,
                }),
                signal: request.signal,
            });

            const data = res.ok ? await res.json() : null;
            const redirectUrl = data?.init?.hppUrl || data?.init?.redirect_url || data?.hppUrl || data?.redirect_url;

            if (redirectUrl) {
                window.location.href = redirectUrl;
                return;
            }

            setErrorMessage(res.status === 401 || res.status === 419 ? SESSION_ERROR : PAYMENT_PAGE_ERROR);
        } catch {
            if (request.signal.aborted) {
                return;
            }
            setErrorMessage(PAYMENT_PAGE_ERROR);
        }

        setIsLoading(false);
    };

    return (
        <dialog
            ref={dialogRef}
            aria-labelledby={`${fieldId}-title`}
            onCancel={(e) => {
                e.preventDefault();
                onClose();
            }}
            onMouseDown={(e) => {
                if (e.target === e.currentTarget) {
                    onClose();
                }
            }}
            className="m-auto w-full max-w-full overflow-hidden rounded-t-3xl bg-slate-950 text-slate-900 shadow-2xl transition duration-200 ease-out backdrop:bg-slate-950/60 motion-reduce:transition-none max-sm:mb-0 max-sm:max-h-[94dvh] sm:max-h-[calc(100dvh-2rem)] sm:max-w-xl sm:rounded-3xl md:max-w-4xl starting:translate-y-4 starting:opacity-0"
        >
            <button
                type="button"
                onClick={onClose}
                className="absolute top-3 right-3 z-10 flex size-10 items-center justify-center rounded-full text-slate-300 transition-colors hover:bg-white/10 hover:text-white focus-visible:outline-2 focus-visible:outline-emerald-500 md:text-slate-500 md:hover:bg-slate-100 md:hover:text-slate-900"
                aria-label="Close checkout"
            >
                <X className="size-5" />
            </button>

            <form
                onSubmit={handleCheckout}
                className="grid max-h-[inherit] overflow-y-auto overscroll-contain md:grid-cols-[5fr_7fr]"
            >
                {/* Order summary */}
                <section className="flex flex-col gap-5 bg-slate-950 p-5 text-slate-300 sm:p-8">
                    <div className="flex items-center gap-4 pr-10 md:flex-col md:items-stretch md:gap-5 md:pr-0">
                        <CourseCover
                            course={course}
                            aspectRatio="wide"
                            className="w-24 shrink-0 rounded-lg md:w-full md:rounded-xl"
                        />
                        <h2
                            id={`${fieldId}-title`}
                            className="line-clamp-3 text-base leading-snug font-bold tracking-tight text-balance text-white md:line-clamp-none md:text-xl"
                        >
                            {course.title}
                        </h2>
                    </div>

                    <ul className="hidden space-y-2.5 text-sm md:block">
                        {included.map((item) => (
                            <li key={item} className="flex items-start gap-2.5">
                                <Check className="mt-0.5 size-4 shrink-0 text-emerald-400" />
                                <span>{item}</span>
                            </li>
                        ))}
                    </ul>

                    <dl className="space-y-2 border-t border-white/15 pt-4 text-sm tabular-nums md:mt-auto">
                        {isB2B && (
                            <>
                                <div className="flex justify-between gap-4">
                                    <dt>
                                        {seats} seats × {formatEuro(basePrice)}
                                    </dt>
                                    <dd className="text-white">{formatEuro(listPrice)}</dd>
                                </div>
                                <div className="flex justify-between gap-4">
                                    <dt>Team discount, 25%</dt>
                                    <dd className="text-emerald-400">−{formatEuro(listPrice - discountedPrice)}</dd>
                                </div>
                                {discountedPrice > TEAM_PRICE_CAP && (
                                    <div className="flex justify-between gap-4">
                                        <dt>Team price cap, {formatEuro(TEAM_PRICE_CAP)}</dt>
                                        <dd className="text-emerald-400">−{formatEuro(discountedPrice - TEAM_PRICE_CAP)}</dd>
                                    </div>
                                )}
                            </>
                        )}
                        <div className="flex items-baseline justify-between gap-4">
                            <dt className="font-semibold text-white">Total</dt>
                            <dd className="text-2xl font-bold tracking-tight text-white md:text-3xl" aria-live="polite">
                                {formatEuro(totalPrice)}
                            </dd>
                        </div>
                    </dl>
                </section>

                {/* Payment */}
                <section className="flex flex-col gap-6 bg-white p-5 sm:p-8">
                    <fieldset>
                        <legend className="mb-2.5 text-sm font-semibold text-slate-900">Who is this course for?</legend>
                        <div className="grid grid-cols-2 gap-1 rounded-xl bg-slate-100 p-1">
                            {PURCHASE_TYPES.map((type) => (
                                <label
                                    key={type.id}
                                    className="flex h-10 cursor-pointer items-center justify-center rounded-lg text-sm font-semibold text-slate-600 transition-colors hover:text-slate-900 has-checked:bg-white has-checked:text-slate-950 has-checked:shadow-xs has-focus-visible:outline-2 has-focus-visible:outline-emerald-600"
                                >
                                    <input
                                        type="radio"
                                        name={`${fieldId}-type`}
                                        value={type.id}
                                        checked={purchaseType === type.id}
                                        onChange={() => setPurchaseType(type.id)}
                                        className="sr-only"
                                    />
                                    {type.label}
                                </label>
                            ))}
                        </div>
                    </fieldset>

                    {isB2B && (
                        <div>
                            <div className="flex items-baseline justify-between">
                                <label htmlFor={`${fieldId}-seats`} className="text-sm font-semibold text-slate-900">
                                    Seats
                                </label>
                                <output htmlFor={`${fieldId}-seats`} className="text-lg font-bold text-slate-950 tabular-nums">
                                    {seats}
                                </output>
                            </div>
                            <input
                                id={`${fieldId}-seats`}
                                type="range"
                                min="5"
                                max="50"
                                step="5"
                                value={seats}
                                onChange={(e) => setSeats(Number(e.target.value))}
                                className="mt-1 h-6 w-full cursor-pointer accent-emerald-700"
                            />
                            <div className="flex justify-between text-xs text-slate-500 tabular-nums" aria-hidden="true">
                                <span>5</span>
                                <span>50</span>
                            </div>
                        </div>
                    )}

                    <fieldset>
                        <legend className="mb-2.5 text-sm font-semibold text-slate-900">Payment method</legend>
                        <div className="divide-y divide-slate-200 overflow-hidden rounded-2xl border border-slate-200">
                            {PAYMENT_METHODS.map((method) => (
                                <label
                                    key={method.id}
                                    className="flex cursor-pointer items-center gap-3 px-4 py-3 transition-colors hover:bg-slate-50 has-checked:bg-emerald-50 has-focus-visible:outline-2 has-focus-visible:-outline-offset-2 has-focus-visible:outline-emerald-600"
                                >
                                    <input
                                        type="radio"
                                        name={`${fieldId}-method`}
                                        value={method.id}
                                        checked={paymentMethod === method.id}
                                        onChange={() => setPaymentMethod(method.id)}
                                        className="size-4.5 shrink-0 cursor-pointer accent-emerald-700 outline-none"
                                    />
                                    <span className="min-w-0 flex-1">
                                        <span className="block text-sm font-semibold text-slate-950">{method.label}</span>
                                        <span className="block text-xs text-slate-600">{method.description}</span>
                                    </span>
                                    <PaymentMarks brands={method.brands} className="shrink-0" />
                                </label>
                            ))}
                        </div>
                    </fieldset>

                    <p className="text-xs leading-relaxed text-slate-600 md:mt-auto">
                        Digital access is activated after payment confirmation. {isB2B && 'Team licenses are one-time purchases with no automatic renewal. '}
                        Read the <a href="/terms" target="_blank" rel="noopener noreferrer" className="text-emerald-700 underline">Terms of Service</a> and <a href="/delivery-and-returns" target="_blank" rel="noopener noreferrer" className="text-emerald-700 underline">Delivery, Withdrawal &amp; Refund Policy</a> before paying. Consumers have a 14-day right of withdrawal; starting a course does not by itself waive that right. These links open in a new tab.
                    </p>

                    <div className="sticky bottom-0 -mx-5 -mb-5 space-y-2.5 border-t border-slate-200 bg-white px-5 pt-3 pb-4 sm:-mx-8 sm:-mb-8 sm:px-8 sm:pb-6 md:-mt-4 md:border-0 md:pb-8">
                        {errorMessage && (
                            <div role="alert" className="flex items-start gap-2.5 rounded-xl bg-rose-50 p-3 text-sm text-rose-900">
                                <AlertCircle className="mt-0.5 size-4 shrink-0 text-rose-600" />
                                <span>{errorMessage}</span>
                            </div>
                        )}

                        {needsCompanyAccount ? (
                            <>
                                <p className="text-sm text-slate-700">
                                    Teams buy from a company account. Register your company with an email that isn’t on NexusEd yet.
                                </p>
                                <Link
                                    href="/register"
                                    className="flex h-13 items-center justify-center rounded-xl bg-emerald-700 px-4 text-base font-semibold text-white transition-colors hover:bg-emerald-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-700"
                                >
                                    Register your company
                                </Link>
                            </>
                        ) : auth.user ? (
                            <button
                                type="submit"
                                disabled={isLoading}
                                className="flex h-13 w-full cursor-pointer items-center justify-center gap-2.5 rounded-xl bg-emerald-700 px-4 text-base font-semibold text-white transition-colors hover:bg-emerald-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-700 disabled:cursor-progress disabled:bg-emerald-800"
                            >
                                {isLoading ? (
                                    <>
                                        <span className="size-4 animate-spin rounded-full border-2 border-white/30 border-t-white" />
                                        <span>Opening the payment page…</span>
                                    </>
                                ) : (
                                    <span className="tabular-nums">
                                        Pay {formatEuro(totalPrice)} {selectedMethod.payWith}
                                    </span>
                                )}
                            </button>
                        ) : (
                            <div className="grid grid-cols-2 gap-2">
                                <Link
                                    href="/login"
                                    className="flex h-13 items-center justify-center rounded-xl bg-emerald-700 px-4 text-base font-semibold text-white transition-colors hover:bg-emerald-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-700"
                                >
                                    Log in to pay
                                </Link>
                                <Link
                                    href="/register"
                                    className="flex h-13 items-center justify-center rounded-xl border border-slate-300 px-4 text-base font-semibold text-slate-900 transition-colors hover:bg-slate-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-700"
                                >
                                    Create account
                                </Link>
                            </div>
                        )}

                        <p className="flex items-center justify-center gap-1.5 text-center text-xs text-slate-600">
                            <Lock className="size-3.5 shrink-0 text-emerald-700" />
                            <span>
                                {auth.user && !needsCompanyAccount
                                    ? selectedMethod.reassurance
                                    : isB2B
                                      ? 'Seats are added to your company account after payment.'
                                      : 'The course is added to your account after payment.'}
                            </span>
                        </p>
                    </div>
                </section>
            </form>
        </dialog>
    );
}
