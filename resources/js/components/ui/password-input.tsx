import { Eye, EyeOff } from 'lucide-react';
import * as React from 'react';

import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';

/**
 * Password field with a show/hide eye button and a Caps Lock warning.
 * Use it for every password on the platform (S20 UI standard).
 */
const PasswordInput = React.forwardRef<HTMLInputElement, Omit<React.ComponentProps<'input'>, 'type'>>(
    ({ className, onKeyUp, onBlur, ...props }, ref) => {
        const [visible, setVisible] = React.useState(false);
        const [capsLock, setCapsLock] = React.useState(false);
        const hintId = props.id ? `${props.id}-caps` : undefined;

        return (
            <div className="grid gap-1.5">
                <div className="relative">
                    <Input
                        ref={ref}
                        type={visible ? 'text' : 'password'}
                        className={cn('pr-12', className)}
                        aria-describedby={capsLock ? hintId : undefined}
                        onKeyUp={(e) => {
                            setCapsLock(e.getModifierState?.('CapsLock') ?? false);
                            onKeyUp?.(e);
                        }}
                        onBlur={(e) => {
                            setCapsLock(false);
                            onBlur?.(e);
                        }}
                        {...props}
                    />
                    <button
                        type="button"
                        onClick={() => setVisible((v) => !v)}
                        className="text-muted-foreground hover:text-foreground focus-visible:ring-ring absolute inset-y-0 right-0 flex w-11 items-center justify-center rounded-r-md focus-visible:ring-2 focus-visible:outline-hidden"
                        aria-label={visible ? 'Hide password' : 'Show password'}
                        aria-pressed={visible}
                        aria-controls={props.id}
                        tabIndex={0}
                    >
                        {visible ? <EyeOff className="size-[18px]" aria-hidden /> : <Eye className="size-[18px]" aria-hidden />}
                    </button>
                </div>
                {capsLock && (
                    <p id={hintId} className="text-xs font-medium text-amber-700 dark:text-amber-400" role="status">
                        Caps Lock is on
                    </p>
                )}
            </div>
        );
    },
);

PasswordInput.displayName = 'PasswordInput';

export { PasswordInput };
