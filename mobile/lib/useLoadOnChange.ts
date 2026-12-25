import { useEffect } from 'react';

/** Start asynchronous initial/reload work after the effect, without a synchronous render cascade.
 * A superseded effect must not start a request that is still waiting to be scheduled.
 * Loaders continue to own their result, error and manual-refresh state.
 */
export function useLoadOnChange(load: () => Promise<unknown>, setLoading?: (loading: boolean) => void): void {
  useEffect(() => {
    let cancelled = false;
    void Promise.resolve().then(() => {
      if (cancelled) return;
      setLoading?.(true);
      return load();
    });
    return () => { cancelled = true; };
  }, [load, setLoading]);
}
