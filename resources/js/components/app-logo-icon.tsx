import { SVGAttributes } from 'react';

/** Grassroots Enterprise mark: a rising path (placeholder until the final logo is supplied). */
export default function AppLogoIcon(props: SVGAttributes<SVGElement>) {
    return (
        <svg
            {...props}
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            strokeWidth={2.2}
            strokeLinecap="round"
            strokeLinejoin="round"
            aria-hidden="true"
            xmlns="http://www.w3.org/2000/svg"
        >
            <path d="M4 18 L10 11 L14 14 L20 6" />
            <path d="M15 6 H20 V11" />
        </svg>
    );
}
