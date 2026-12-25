import { Component } from 'react';
import type { ReactNode } from 'react';

type Props = {
    children: ReactNode;
    onError: () => void;
};

/**
 * Removes a 3D scene that fails, so the flat picture behind it can show.
 */
export default class WebGLErrorBoundary extends Component<
    Props,
    { hasError: boolean }
> {
    state = { hasError: false };

    static getDerivedStateFromError() {
        return { hasError: true };
    }

    componentDidCatch() {
        this.props.onError();
    }

    render() {
        return this.state.hasError ? null : this.props.children;
    }
}
