type PendingConfirmation = {
    id: number;
    message: string;
};

let nextId = 0;
let pending: PendingConfirmation | null = null;
let settle: ((answer: boolean | null) => void) | null = null;
const listeners = new Set<() => void>();

export function subscribeConfirmation(listener: () => void): () => void {
    listeners.add(listener);
    return () => { listeners.delete(listener); };
}

export function getPendingConfirmation(): PendingConfirmation | null {
    return pending;
}

/** Null means interrupted (navigation or another prompt); false is an explicit No. */
export function requestConfirmation(message: string): Promise<boolean | null> {
    if (pending) return Promise.resolve(null);
    return new Promise((resolve) => {
        pending = { id: ++nextId, message };
        settle = resolve;
        listeners.forEach(listener => listener());
    });
}

export function resolveConfirmation(id: number, answer: boolean | null): void {
    if (pending?.id !== id) return;
    const resolve = settle;
    pending = null;
    settle = null;
    listeners.forEach(listener => listener());
    resolve?.(answer);
}

export function cancelConfirmation(): void {
    if (pending) resolveConfirmation(pending.id, null);
}

/**
 * Only for synchronous navigation cancellation and draft recovery. Awaiting a
 * dialog in these paths would let navigation or the autosave timer run first.
 */
export function confirmBeforeNavigationOrDraftRestore(message: string): boolean {
    return window.confirm(message);
}

/** A partially saved payment must acknowledge the warning before navigating. */
export function acknowledgePartialSave(message: string): void {
    window.alert(message);
}
