import { useThree } from '@react-three/fiber';
import { SVG3D } from '3dsvg';
import { useEffect } from 'react';
import type { ComponentProps } from 'react';

type Props = ComponentProps<typeof SVG3D> & {
    isPlaying: boolean;
};

/**
 * The 3D part of Logo3D, in its own file so that it loads only when needed.
 */
export default function Logo3DScene({ isPlaying, ...props }: Props) {
    return (
        <SVG3D {...props}>
            <Playback isPlaying={isPlaying} />
        </SVG3D>
    );
}

/** SVG3D has no pause of its own, and would keep drawing off the screen. */
function Playback({ isPlaying }: { isPlaying: boolean }) {
    const frameloop = useThree((state) => state.frameloop);
    const setFrameloop = useThree((state) => state.setFrameloop);
    const wanted = isPlaying ? 'always' : 'never';

    useEffect(() => {
        if (frameloop !== wanted) {
            setFrameloop(wanted);
        }
    }, [frameloop, setFrameloop, wanted]);

    return null;
}
