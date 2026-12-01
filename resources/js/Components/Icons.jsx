/**
 * Ikony inline, bez biblioteki.
 *
 * Pieć ikon nie uzasadnia kolejnej zależności w package.json — a inline
 * dziedziczą currentColor, więc działają w obu motywach bez konfiguracji.
 */

export function CheckIcon({ className = '' }) {
    return (
        <svg className={className} viewBox="0 0 16 16" fill="none" aria-hidden="true">
            <path
                d="M3.5 8.5l3 3 6-7"
                stroke="currentColor"
                strokeWidth="2"
                strokeLinecap="round"
                strokeLinejoin="round"
            />
        </svg>
    );
}

export function ClockIcon({ className = '' }) {
    return (
        <svg className={className} viewBox="0 0 16 16" fill="none" aria-hidden="true">
            <circle cx="8" cy="8" r="6.25" stroke="currentColor" strokeWidth="1.5" />
            <path d="M8 4.75V8l2.25 1.5" stroke="currentColor" strokeWidth="1.5" strokeLinecap="round" />
        </svg>
    );
}

export function CalendarIcon({ className = '' }) {
    return (
        <svg className={className} viewBox="0 0 16 16" fill="none" aria-hidden="true">
            <rect x="2.25" y="3.75" width="11.5" height="10" rx="2" stroke="currentColor" strokeWidth="1.5" />
            <path d="M2.25 6.75h11.5M5.5 2.25v2.5M10.5 2.25v2.5" stroke="currentColor" strokeWidth="1.5" strokeLinecap="round" />
        </svg>
    );
}

export function AlertIcon({ className = '' }) {
    return (
        <svg className={className} viewBox="0 0 16 16" fill="none" aria-hidden="true">
            <path
                d="M8 2.75l5.5 10.5H2.5L8 2.75z"
                stroke="currentColor"
                strokeWidth="1.5"
                strokeLinejoin="round"
            />
            <path d="M8 6.75v2.5" stroke="currentColor" strokeWidth="1.5" strokeLinecap="round" />
            <circle cx="8" cy="11.25" r="0.75" fill="currentColor" />
        </svg>
    );
}

export function SparkIcon({ className = '' }) {
    return (
        <svg className={className} viewBox="0 0 16 16" fill="none" aria-hidden="true">
            <path
                d="M8 1.75l1.4 3.85L13.25 7l-3.85 1.4L8 12.25 6.6 8.4 2.75 7l3.85-1.4L8 1.75z"
                stroke="currentColor"
                strokeWidth="1.4"
                strokeLinejoin="round"
            />
            <path d="M12.75 11.25l.45 1.3 1.3.45-1.3.45-.45 1.3-.45-1.3-1.3-.45 1.3-.45.45-1.3z" fill="currentColor" />
        </svg>
    );
}

export function TrashIcon({ className = '' }) {
    return (
        <svg className={className} viewBox="0 0 16 16" fill="none" aria-hidden="true">
            <path
                d="M3.25 5.25h9.5M6.25 5.25V3.75h3.5v1.5M4.75 5.25l.5 7.5h5.5l.5-7.5"
                stroke="currentColor"
                strokeWidth="1.5"
                strokeLinecap="round"
                strokeLinejoin="round"
            />
        </svg>
    );
}

export function SunIcon({ className = '' }) {
    return (
        <svg className={className} viewBox="0 0 16 16" fill="none" aria-hidden="true">
            <circle cx="8" cy="8" r="3.25" stroke="currentColor" strokeWidth="1.5" />
            <path
                d="M8 1.5v1.5M8 13v1.5M1.5 8h1.5M13 8h1.5M3.4 3.4l1.1 1.1M11.5 11.5l1.1 1.1M12.6 3.4l-1.1 1.1M4.5 11.5l-1.1 1.1"
                stroke="currentColor"
                strokeWidth="1.5"
                strokeLinecap="round"
            />
        </svg>
    );
}

export function MoonIcon({ className = '' }) {
    return (
        <svg className={className} viewBox="0 0 16 16" fill="none" aria-hidden="true">
            <path
                d="M13.25 9.75A5.75 5.75 0 016.25 2.75a5.75 5.75 0 107 7z"
                stroke="currentColor"
                strokeWidth="1.5"
                strokeLinejoin="round"
            />
        </svg>
    );
}
