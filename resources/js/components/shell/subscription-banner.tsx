import { Link, usePage } from "@inertiajs/react";
import { AnimatePresence, m } from "motion/react";
import { AlarmClock, ArrowRight, ShieldAlert, X } from "lucide-react";
import { useEffect, useState } from "react";
import { useCan } from "@/hooks/use-can";
import { tenantUrl } from "@/lib/urls";

export type SubscriptionInfo = {
    status: "trial" | "active" | "grace" | "locked" | "suspended";
    expiring: boolean;
    ends_at: string | null;
    grace_ends_at: string | null;
    days_left: number | null;
    grace_days_left: number | null;
    plan: string | null;
    can_write: boolean;
    suspended_reason: string | null;
};

function useCountdown(target: string | null) {
    const [now, setNow] = useState(() => Date.now());
    useEffect(() => {
        const t = setInterval(() => setNow(Date.now()), 1000);
        return () => clearInterval(t);
    }, []);
    const diff = Math.max(0, (target ? new Date(target).getTime() : now) - now);
    return {
        days: Math.floor(diff / 86_400_000),
        hours: Math.floor((diff / 3_600_000) % 24),
        minutes: Math.floor((diff / 60_000) % 60),
        seconds: Math.floor((diff / 1000) % 60),
    };
}

/** One digit group that rolls smoothly when its value changes. */
function Unit({ value, label }: { value: number; label: string }) {
    const text = String(value).padStart(2, "0");
    return (
        <div className="flex flex-col items-center">
            <div className="relative flex h-10 w-12 items-center justify-center overflow-hidden rounded-lg bg-white/15 font-heading text-xl font-bold tabular-nums ring-1 ring-white/20 sm:h-11 sm:w-14 sm:text-2xl">
                <AnimatePresence mode="popLayout" initial={false}>
                    <m.span
                        key={text}
                        initial={{ y: "-100%", opacity: 0 }}
                        animate={{ y: 0, opacity: 1 }}
                        exit={{ y: "100%", opacity: 0 }}
                        transition={{
                            duration: 0.35,
                            ease: [0.22, 1, 0.36, 1],
                        }}
                    >
                        {text}
                    </m.span>
                </AnimatePresence>
            </div>
            <span className="mt-1 text-[10px] tracking-wide uppercase opacity-80">
                {label}
            </span>
        </div>
    );
}

/**
 * - Expiring (≤ 7 days): animated red countdown card with a Renew button.
 * - Grace (expired): red read-only bar on every page.
 */
export function SubscriptionBanner() {
    const { subscription, tenant, auth } = usePage<{
        subscription?: SubscriptionInfo;
    }>().props;
    const can = useCan();
    const [hidden, setHidden] = useState(() => {
        try {
            return sessionStorage.getItem("trial-banner-hidden") === "1";
        } catch {
            return false;
        }
    });
    const hide = () => {
        setHidden(true);
        try {
            sessionStorage.setItem("trial-banner-hidden", "1");
        } catch {
            /* private mode: hide for this page only */
        }
    };
    const left = useCountdown(
        subscription?.status === "grace"
            ? subscription.grace_ends_at
            : (subscription?.ends_at ?? null),
    );

    // Only the school's owner/admin (whoever can see billing) sees the trial
    // and renewal banner. Teachers, other staff, students and parents never do.
    const canBill = can("billing.view") || Boolean(auth.user?.is_owner);
    if (
        !subscription ||
        !tenant ||
        !canBill ||
        auth.user?.user_type === "student" ||
        auth.user?.user_type === "parent"
    )
        return null;
    const billing = tenantUrl(tenant.slug, "billing");

    if (subscription.status === "grace") {
        return (
            <div
                role="alert"
                className="flex flex-col gap-2 bg-gradient-to-r from-red-700 to-rose-600 px-4 py-2.5 text-white sm:flex-row sm:items-center sm:justify-center sm:gap-4"
            >
                <p className="flex items-center gap-2 text-small font-medium">
                    <ShieldAlert className="size-4 shrink-0" />
                    Subscription expired — your institution is read-only. Access
                    will be locked in{" "}
                    {left.days > 0
                        ? `${left.days} day${left.days === 1 ? "" : "s"} ${left.hours}h`
                        : `${left.hours}h ${left.minutes}m`}
                    .
                </p>
                {canBill && (
                    <Link
                        href={billing}
                        className="inline-flex w-fit items-center gap-1.5 rounded-lg bg-white px-3 py-1 text-small font-semibold text-red-700 transition hover:bg-white/90"
                    >
                        Renew now <ArrowRight className="size-3.5" />
                    </Link>
                )}
            </div>
        );
    }

    if (!subscription.expiring || !subscription.ends_at) return null;
    const title =
        subscription.status === "trial" ? "Free trial" : "Subscription";
    const short =
        left.days > 0
            ? `${left.days}d ${left.hours}h`
            : `${left.hours}h ${left.minutes}m`;

    return (
        <>
            {/* Phones: one slim line that can be hidden for this visit. */}
            {!hidden && (
                <div
                    role="status"
                    className="mx-3 mt-3 flex items-center gap-2 rounded-xl bg-gradient-to-r from-red-600 to-rose-600 py-1.5 pr-1.5 pl-3 text-white shadow-sm md:hidden"
                >
                    <AlarmClock className="size-4 shrink-0" />
                    <p className="min-w-0 flex-1 truncate text-small">
                        <span className="font-semibold">{title}</span> ends in{" "}
                        <span className="font-semibold tabular-nums">
                            {short}
                        </span>
                    </p>
                    {canBill && (
                        <Link
                            href={billing}
                            className="inline-flex h-8 shrink-0 items-center gap-1 rounded-lg bg-white px-2.5 text-xs font-semibold text-red-700"
                        >
                            Renew <ArrowRight className="size-3.5" />
                        </Link>
                    )}
                    <button
                        type="button"
                        onClick={hide}
                        aria-label="Hide for now"
                        className="flex size-8 shrink-0 items-center justify-center rounded-lg hover:bg-white/15"
                    >
                        <X className="size-4" />
                    </button>
                </div>
            )}
            <m.div
                initial={{ opacity: 0, y: -8 }}
                animate={{ opacity: 1, y: 0 }}
                role="status"
                className="relative mx-4 mt-4 hidden overflow-hidden rounded-2xl md:block bg-gradient-to-r from-red-600 via-rose-600 to-red-700 p-4 text-white shadow-lg shadow-red-900/20 sm:mx-6 lg:mx-8"
            >
                <div
                    className="pointer-events-none absolute -top-10 -right-10 size-40 rounded-full bg-white/10 blur-2xl"
                    aria-hidden
                />
                <div className="relative flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
                    <div className="flex items-start gap-3">
                        <span className="flex size-10 shrink-0 animate-pulse items-center justify-center rounded-xl bg-white/15">
                            <AlarmClock className="size-5" />
                        </span>
                        <div>
                            <p className="font-heading font-semibold">
                                {subscription.status === "trial"
                                    ? "Your free trial is ending soon"
                                    : "Your subscription is ending soon"}
                            </p>
                            <p className="text-small opacity-90">
                                Renew before it ends to keep every feature. Your
                                data is always safe.
                            </p>
                        </div>
                    </div>
                    <div className="flex flex-wrap items-center gap-3">
                        <div
                            className="flex gap-1.5"
                            aria-label={`${left.days} days ${left.hours} hours ${left.minutes} minutes left`}
                        >
                            <Unit value={left.days} label="Days" />
                            <Unit value={left.hours} label="Hours" />
                            <Unit value={left.minutes} label="Mins" />
                            <Unit value={left.seconds} label="Secs" />
                        </div>
                        {canBill && (
                            <Link
                                href={billing}
                                className="inline-flex h-10 items-center gap-1.5 rounded-xl bg-white px-4 text-small font-semibold text-red-700 shadow transition hover:-translate-y-px hover:bg-white/95"
                            >
                                Renew now <ArrowRight className="size-4" />
                            </Link>
                        )}
                    </div>
                </div>
            </m.div>
        </>
    );
}
