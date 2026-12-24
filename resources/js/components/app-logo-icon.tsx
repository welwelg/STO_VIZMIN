import type { SVGAttributes } from 'react';

/**
 * The STO VizMin ship. Its colors come from the --logo-* tokens in app.css, so
 * it follows light and dark mode without color classes on the element.
 */
export default function AppLogoIcon(props: SVGAttributes<SVGElement>) {
    return (
        <svg
            aria-hidden="true"
            {...props}
            viewBox="7 7 186 136"
            fill="none"
            xmlns="http://www.w3.org/2000/svg"
        >
            <g className="fill-logo-ship">
                <path
                    fillRule="evenodd"
                    d="M23.7 18.9h16.5a4 4 0 0 1 4 4v45.9H19.7V22.9a4 4 0 0 1 4-4ZM25.9 25.9a1 1 0 0 0-1 1v4.7a1 1 0 0 0 1 1h12.1a1 1 0 0 0 1-1v-4.7a1 1 0 0 0-1-1Z"
                />
                <path d="M8 73.9H164.2L191.7 61.4L170.4 111Q166.2 120.6 157 120.6H35Q27.7 120.6 24.5 113Z" />
            </g>
            <g className="fill-logo-cargo">
                <rect x="49.2" y="51.2" width="33.3" height="17.7" rx="2.4" />
                <rect x="87.3" y="29.3" width="33.3" height="17.7" rx="2.4" />
                <rect x="125.4" y="7.9" width="33.3" height="17.7" rx="2.4" />
            </g>
            <g className="fill-logo-sea">
                <rect x="87.3" y="51.2" width="33.3" height="17.7" rx="2.4" />
                <rect x="125.4" y="29.3" width="33.3" height="17.7" rx="2.4" />
                <rect x="125.4" y="51.2" width="33.3" height="17.7" rx="2.4" />
            </g>
            <path
                className="stroke-logo-sea"
                d="M16.4 133.8q13.87-10.4 27.73 0t27.73 0t27.73 0t27.73 0t27.73 0t27.73 0"
                strokeWidth="6.6"
                strokeLinecap="round"
            />
        </svg>
    );
}
