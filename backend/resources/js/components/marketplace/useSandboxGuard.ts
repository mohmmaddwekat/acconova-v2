import { useCallback, useRef, useState, type SyntheticEvent } from 'react';

/**
 * A sandboxed tool frame loads exactly once. A second load means the tool moved its own frame to another address,
 * which is the one way a script with no network access could still carry data out. The frame is then removed.
 */
export function useSandboxGuard(): { blocked: boolean; onLoad: (event: SyntheticEvent<HTMLIFrameElement>) => void } {
    const loads = useRef(0);
    const [blocked, setBlocked] = useState(false);

    const onLoad = useCallback((event: SyntheticEvent<HTMLIFrameElement>): void => {
        loads.current += 1;

        if (loads.current > 1) {
            event.currentTarget.src = 'about:blank';
            setBlocked(true);
        }
    }, []);

    return { blocked, onLoad };
}
