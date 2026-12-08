import { cn } from '@/lib/utils';
import type { ComponentProps, ReactNode } from 'react';

type ButtonVariant = 'primary' | 'secondary' | 'ghost' | 'accent';

const buttonBase =
    'inline-flex items-center justify-center gap-2 rounded-[var(--radius-control)] font-medium whitespace-nowrap transition-[background-color,border-color,color,transform] duration-150 ease-[var(--ease-out)] active:scale-[0.98] disabled:pointer-events-none disabled:opacity-50';

const buttonVariants: Record<ButtonVariant, string> = {
    primary: 'bg-ink text-white hover:bg-[#2a2a2a]',
    accent: 'bg-accent text-white hover:bg-accent-ink',
    secondary: 'bg-card text-ink border border-line-strong hover:bg-raised',
    ghost: 'text-ink-2 hover:bg-raised hover:text-ink',
};

const buttonSizes = { sm: 'h-8 px-3 text-[13px]', md: 'h-9 px-4 text-[14px]', lg: 'h-11 px-5 text-[15px]' };

export function Button({
    variant = 'secondary',
    size = 'md',
    className,
    ...props
}: ComponentProps<'button'> & { variant?: ButtonVariant; size?: keyof typeof buttonSizes }) {
    return <button className={cn(buttonBase, buttonVariants[variant], buttonSizes[size], className)} {...props} />;
}

const fieldBase =
    'w-full rounded-[var(--radius-control)] border border-line-strong bg-card px-3 text-[14px] text-ink placeholder:text-ink-3 transition-[border-color,box-shadow] duration-150 focus:border-accent focus:outline-none focus:ring-3 focus:ring-accent-soft';

export function Input({ className, ...props }: ComponentProps<'input'>) {
    return <input className={cn(fieldBase, 'h-10', className)} {...props} />;
}

export function Textarea({ className, ...props }: ComponentProps<'textarea'>) {
    return <textarea className={cn(fieldBase, 'min-h-32 resize-y py-2.5 leading-[22px]', className)} {...props} />;
}

export function Select({ className, ...props }: ComponentProps<'select'>) {
    return (
        <select
            className={cn(
                fieldBase,
                "h-8 appearance-none bg-[url(\"data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' fill='none' stroke='%23737373' stroke-width='1.5'%3E%3Cpath d='m3 4.5 3 3 3-3'/%3E%3C/svg%3E\")] bg-[position:right_8px_center] bg-no-repeat pr-7 text-[13px]",
                className,
            )}
            {...props}
        />
    );
}

export function Label({ className, ...props }: ComponentProps<'label'>) {
    return <label className={cn('text-[13px] font-medium text-ink', className)} {...props} />;
}

export function Card({ className, ...props }: ComponentProps<'section'>) {
    return <section className={cn('rounded-[var(--radius-card)] border border-line bg-card', className)} {...props} />;
}

export function CardHeader({ title, meta, children, className }: { title: ReactNode; meta?: ReactNode; children?: ReactNode; className?: string }) {
    return (
        <header className={cn('flex min-h-12 items-center justify-between gap-4 border-b border-line px-5 py-3', className)}>
            <div className="flex min-w-0 items-baseline gap-3">
                <h2 className="text-[14px] font-medium text-ink">{title}</h2>
                {meta && <span className="truncate text-[13px] text-ink-3">{meta}</span>}
            </div>
            {children}
        </header>
    );
}

export function Mono({ className, ...props }: ComponentProps<'span'>) {
    return <span className={cn('font-mono text-[12px] tnum', className)} {...props} />;
}

export function Dot({ className }: { className?: string }) {
    return <span aria-hidden className={cn('inline-block size-1.5 shrink-0 rounded-full', className)} />;
}

export function PageHeader({ title, description, children }: { title: string; description?: ReactNode; children?: ReactNode }) {
    return (
        <header className="flex flex-wrap items-end justify-between gap-4 pb-6">
            <div className="max-w-2xl">
                <h1 className="text-[26px] leading-8 font-medium tracking-[-0.01em] text-ink">{title}</h1>
                {description && <p className="mt-2 text-[14px] leading-[22px] text-ink-2">{description}</p>}
            </div>
            {children && <div className="flex items-center gap-2">{children}</div>}
        </header>
    );
}

export function Empty({ children }: { children: ReactNode }) {
    return <div className="px-5 py-10 text-center text-[13px] text-ink-3">{children}</div>;
}
