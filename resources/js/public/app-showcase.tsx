import { ChevronLeft, ChevronRight, Pause, Play } from 'lucide-react';
import { animate, motion, useInView, useMotionValue, useMotionValueEvent, useReducedMotion, useTransform, type MotionValue } from 'motion/react';
import { StrictMode, useCallback, useEffect, useRef, useState, type KeyboardEvent } from 'react';
import { createRoot } from 'react-dom/client';

type Picture = { src: string; small: string; alt: string; bar: string; light: boolean };
type Slide = { label: string; title: string; text: string; urdu: string; color: keyof typeof COLORS; picture: Picture };

/** Panel colours; `ink` = dark text on a light panel. */
const COLORS = {
    dark: { bg: '#0d1f22', ink: false },
    gold: { bg: '#f5c04e', ink: true },
    green: { bg: '#0b7a5c', ink: false },
    indigo: { bg: '#3a3aa6', ink: false },
    mint: { bg: '#d5efe3', ink: true },
};
const STAY_MS = 5000;
const SPRING = { type: 'spring', stiffness: 210, damping: 30, mass: 0.9 } as const;

/** How far slide i is from the middle, the short way round (…, -1, 0, 1, …). */
const distance = (i: number, pos: number, n: number) => ((((i - pos + n / 2) % n) + n) % n) - n / 2;

function Phone({ slide, i, n, pos, spread, step, active, onPick }: { slide: Slide; i: number; n: number; pos: MotionValue<number>; spread: MotionValue<number>; step: number; active: boolean; onPick: () => void }) {
    const d = useTransform(pos, (p) => distance(i, p, n));
    const x = useTransform([d, spread], ([v, out]: number[]) => v * step * out);
    const y = useTransform(d, (v) => Math.min(Math.abs(v), 2) * 34);
    const scale = useTransform(d, (v) => 1 - Math.min(Math.abs(v), 2) * 0.12);
    const rotateY = useTransform([d, spread], ([v, out]: number[]) => Math.max(-2, Math.min(2, v)) * -16 * out);
    const opacity = useTransform(d, (v) => Math.max(0, Math.min(1, (1.75 - Math.abs(v)) / 0.5)));
    const zIndex = useTransform(d, (v) => 50 - Math.round(Math.abs(v) * 10));
    const visibility = useTransform(d, (v) => (Math.abs(v) > 1.75 ? 'hidden' : 'visible'));
    const { picture: p } = slide;

    return (
        <motion.div style={{ x, y, scale, rotateY, opacity, zIndex, visibility }} className="mk-app-phone will-change-transform" onClick={active ? undefined : onPick} aria-hidden={!active}>
            <div className="mk-app-frame">
                <div className="mk-app-screen" style={{ background: p.bar }}>
                    <div className={`mk-app-clock ${p.light ? 'text-white' : 'text-slate-900'}`} aria-hidden><span>9:30</span><i /><b /></div>
                    <img src={p.src} srcSet={`${p.small} 360w, ${p.src} 640w`} sizes="(min-width: 1024px) 290px, 60vw" width={640} height={1387} alt={active ? p.alt : ''} draggable={false} decoding={i === 0 ? 'sync' : 'async'} className="pointer-events-none select-none" />
                </div>
            </div>
        </motion.div>
    );
}

function AppShowcase({ slides, hero }: { slides: Slide[]; hero: boolean }) {
    const n = slides.length;
    const still = useReducedMotion() ?? false;
    const root = useRef<HTMLDivElement>(null);
    const stage = useRef<HTMLDivElement>(null);
    const inView = useInView(root, { amount: 0.3 });
    const pos = useMotionValue(0);
    const spread = useMotionValue(still ? 1 : 0); // 0: the side phones are behind the middle one
    const [index, setIndex] = useState(0);
    const [playing, setPlaying] = useState(!still);
    const [held, setHeld] = useState(false); // mouse over, keyboard inside, or a finger on it
    const [step, setStep] = useState(220);
    const target = useRef(0);
    const from = useRef(0);
    const swiped = useRef(false); // the click that ends a swipe is not a tap on a phone
    const color = COLORS[slides[index].color] ?? COLORS.green;

    useEffect(() => {
        const el = stage.current;
        if (!el) return;
        const measure = () => setStep(((el.firstElementChild as HTMLElement | null)?.offsetWidth || 240) * 0.9);
        const ro = new ResizeObserver(measure);
        ro.observe(el);
        measure();
        return () => ro.disconnect();
    }, []);

    // The first time it is seen, the side phones come out from behind the middle one.
    useEffect(() => {
        if (inView && !still) animate(spread, 1, { type: 'spring', stiffness: 90, damping: 17, delay: 0.15 });
    }, [inView, still, spread]);

    useMotionValueEvent(pos, 'change', (p) => setIndex(((Math.round(p) % n) + n) % n));

    /** To a position on the endless line (not a slide number), so it never runs back through all of them. */
    const glide = useCallback((to: number) => {
        target.current = to;
        if (still) pos.set(to);
        else animate(pos, to, SPRING);
    }, [pos, still]);
    const move = (by: number) => {
        setPlaying(false); // a person took over
        glide(target.current + by); // from where it is going, so quick clicks all count
    };
    const goTo = (i: number) => move(Math.round(distance(i, target.current, n)));

    useEffect(() => {
        if (!playing || !inView || held || still) return;
        const t = window.setTimeout(() => !document.hidden && glide(target.current + 1), STAY_MS);
        return () => window.clearTimeout(t);
    }, [playing, inView, held, still, index, glide, pos]);

    const onKey = (e: KeyboardEvent) => {
        if (e.key !== 'ArrowRight' && e.key !== 'ArrowLeft') return;
        e.preventDefault();
        move(e.key === 'ArrowRight' ? 1 : -1);
    };

    const dark = hero || !color.ink; // the hero's controls lie on a dark strip of their own
    const button = `grid size-11 shrink-0 place-items-center rounded-full transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-current ${dark ? 'bg-white/15 hover:bg-white/25' : 'bg-black/10 hover:bg-black/20'}`;
    const controls = (
        <div className={hero ? 'mk-app-controls' : 'mt-4 flex items-center gap-2 max-[360px]:gap-1 lg:mt-9'}>
            <button type="button" className={button} onClick={() => move(-1)} aria-label="Previous screen"><ChevronLeft className="size-5" aria-hidden /></button>
            <button type="button" className={button} onClick={() => move(1)} aria-label="Next screen"><ChevronRight className="size-5" aria-hidden /></button>
            <div className={`flex items-center justify-center ${hero ? '' : 'flex-1 lg:flex-none lg:px-2'}`}>
                {slides.map((s, i) => (
                    <button key={i} type="button" onClick={() => goTo(i)} aria-label={`${s.label}: ${s.title}`} aria-current={i === index} className="grid h-11 min-w-0 place-items-center px-[3px] max-[360px]:px-[2px] focus-visible:outline-2 focus-visible:outline-current sm:px-1">
                        <span className={`relative block h-2 overflow-hidden rounded-full transition-[width] duration-300 ${i === index ? 'w-8 max-[360px]:w-5' : 'w-2 max-[360px]:w-1.5'} ${dark ? 'bg-white/35' : 'bg-black/25'}`}>
                            {i === index && <span key={`${index}-${playing}`} className="mk-app-progress absolute inset-0 origin-left rounded-full bg-current" style={playing && !still ? { animation: `mk-app-progress ${STAY_MS}ms linear both`, animationPlayState: held || !inView ? 'paused' : 'running' } : undefined} />}
                        </span>
                    </button>
                ))}
            </div>
            {!still && <button type="button" className={button} onClick={() => setPlaying((v) => !v)} aria-label={playing ? 'Pause' : 'Play'}>{playing ? <Pause className="size-4" aria-hidden /> : <Play className="size-4" aria-hidden />}</button>}
        </div>
    );

    return (
        <motion.div
            ref={root} role="group" aria-roledescription="carousel" aria-label="Screens of the TaleemERP app" onKeyDown={onKey}
            onPointerEnter={(e) => e.pointerType === 'mouse' && setHeld(true)} onPointerLeave={() => setHeld(false)}
            onFocus={(e) => setHeld(e.target.matches(':focus-visible'))} onBlur={() => setHeld(false)}
            initial={false} animate={{ backgroundColor: color.bg, color: color.ink ? '#0f1a1c' : '#ffffff' }} transition={{ duration: still ? 0 : 0.7, ease: 'easeInOut' }}
            className={`mk-app-panel ${hero ? '' : 'lg:grid lg:grid-cols-[1fr_1.15fr] lg:rounded-[2.5rem]'}`}
        >
            <div className={hero ? 'mk-app-text' : 'relative z-10 flex flex-col px-6 pt-7 max-[360px]:px-5 sm:px-10 sm:pt-10 lg:justify-center lg:py-12 lg:pl-14'}>
                {/* All texts share one grid cell: the panel never changes its height. */}
                <div className="grid" aria-live={playing ? 'off' : 'polite'}>
                    {slides.map((s, i) => (
                        <motion.div
                            key={i} aria-hidden={i !== index} role="group" aria-roledescription="slide" aria-label={`${i + 1} of ${n}`} className={`col-start-1 row-start-1 ${i === index ? '' : 'pointer-events-none'}`}
                            initial={false} animate={i === index ? { opacity: 1, y: 0, transition: { duration: 0.45, delay: still ? 0 : 0.12, ease: [0.22, 1, 0.36, 1] } } : { opacity: 0, y: still ? 0 : 14, transition: { duration: 0.18 } }}
                        >
                            {hero ? (
                                <div className="flex items-end justify-between gap-3 max-sm:block">
                                    <div>
                                        <p className="mk-app-label">{s.label}</p>
                                        <p className="mk-app-title">{s.title}</p>
                                    </div>
                                    {s.urdu && <p lang="ur" dir="rtl" className="mk-urdu shrink-0 max-sm:w-fit">{s.urdu}</p>}
                                </div>
                            ) : (
                                <>
                                    <p className="text-sm font-semibold opacity-90">{s.label}</p>
                                    <h3 className="mt-2 font-heading text-[1.7rem] leading-[1.12] font-bold tracking-tight text-balance sm:text-4xl lg:text-[2.9rem]">{s.title}</h3>
                                    {s.urdu && <p lang="ur" dir="rtl" className="mk-urdu mt-2 w-fit text-[1.35rem] sm:text-3xl lg:mt-3">{s.urdu}</p>}
                                    <p className="mt-2 max-w-md text-[0.95rem] leading-relaxed opacity-90 sm:text-lg lg:mt-5 lg:max-w-sm">{s.text}</p>
                                </>
                            )}
                        </motion.div>
                    ))}
                </div>
                {!hero && controls}
            </div>

            <motion.div
                ref={stage} className={`mk-app-stage cursor-grab touch-pan-y active:cursor-grabbing ${hero ? '' : 'mt-5 lg:mt-12'}`} style={{ perspective: 1300 }}
                onPointerDown={() => { swiped.current = false; }}
                onPanStart={() => { pos.stop(); from.current = pos.get(); setHeld(true); }}
                onPan={(_, info) => {
                    pos.set(from.current - info.offset.x / step);
                    if (Math.abs(info.offset.x) > 8) swiped.current = true;
                }}
                onPanEnd={(_, info) => {
                    setHeld(false);
                    if (swiped.current) setPlaying(false); // scrolling the page past it is no swipe
                    const start = Math.round(from.current);
                    const to = Math.round(pos.get() - (info.velocity.x * 0.16) / step);
                    glide(Math.max(start - 2, Math.min(start + 2, to)));
                }}
            >
                {slides.map((s, i) => <Phone key={i} slide={s} i={i} n={n} pos={pos} spread={spread} step={step} active={i === index} onPick={() => !swiped.current && goTo(i)} />)}
            </motion.div>
            {hero && controls}
        </motion.div>
    );
}

export function mountAppShowcase(): void {
    document.querySelectorAll<HTMLElement>('[data-app-showcase]').forEach((el) => {
        const slides = JSON.parse(el.dataset.slides ?? '[]') as Slide[];
        // The sideways line needs a few slides to go round; fewer stay as the plain list.
        if (slides.length < 4) return;
        createRoot(el).render(<StrictMode><AppShowcase slides={slides} hero={el.dataset.appShowcase === 'hero'} /></StrictMode>);
        el.classList.add('is-ready');
    });
}
