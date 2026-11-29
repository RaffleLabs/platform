import { SVGAttributes } from 'react';

/** RaffleLabs mark: a ticket stub with a perforation. */
export default function AppLogoIcon(props: SVGAttributes<SVGElement>) {
    return (
        <svg {...props} viewBox="0 0 32 32" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
            <path
                fillRule="evenodd"
                d="M5 7a2 2 0 0 0-2 2v4a3 3 0 0 1 0 6v4a2 2 0 0 0 2 2h22a2 2 0 0 0 2-2v-4a3 3 0 0 1 0-6V9a2 2 0 0 0-2-2H5Zm15 3.5a1 1 0 1 0-2 0v1a1 1 0 1 0 2 0v-1Zm0 5a1 1 0 1 0-2 0v1a1 1 0 1 0 2 0v-1Zm0 5a1 1 0 1 0-2 0v1a1 1 0 1 0 2 0v-1Z"
            />
        </svg>
    );
}
