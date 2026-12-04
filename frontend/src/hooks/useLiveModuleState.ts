import { useCallback, useEffect, useRef, useState } from 'react';
import { apiClient } from '../api/client';

/**
 * Syncs a module's state with MySQL (/api/v1/store/:scope/:moduleKey)
 * while keeping localStorage as an instant cache/fallback.
 */
export function useLiveModuleState<T>(scope: string, moduleKey: string, initialValue: T) {
  const storageKey = `erp_live_${scope}_${moduleKey}`;
  const [state, setState] = useState<T>(() => {
    try {
      const cached = localStorage.getItem(storageKey);
      if (cached !== null) return JSON.parse(cached) as T;
    } catch {
      // ignore parse errors
    }
    return initialValue;
  });

  const hydratedRef = useRef(false);

  useEffect(() => {
    let active = true;
    hydratedRef.current = false;
    apiClient
      .get(`/store/${encodeURIComponent(scope)}/${encodeURIComponent(moduleKey)}`)
      .then((res) => {
        if (!active) return;
        const remote = res.data?.data;
        if (remote !== null && remote !== undefined) {
          setState(remote as T);
          try {
            localStorage.setItem(storageKey, JSON.stringify(remote));
          } catch {
            // ignore
          }
        }
        hydratedRef.current = true;
      })
      .catch(() => {
        hydratedRef.current = true;
      });
    return () => {
      active = false;
    };
  }, [scope, moduleKey, storageKey]);

  const updateState = useCallback(
    (updater: T | ((prev: T) => T)) => {
      setState((prev) => {
        const next = typeof updater === 'function' ? (updater as (p: T) => T)(prev) : updater;
        try {
          localStorage.setItem(storageKey, JSON.stringify(next));
        } catch {
          // ignore
        }
        apiClient
          .put(`/store/${encodeURIComponent(scope)}/${encodeURIComponent(moduleKey)}`, { data: next })
          .catch(() => {});
        return next;
      });
    },
    [scope, moduleKey, storageKey],
  );

  return [state, updateState] as const;
}
