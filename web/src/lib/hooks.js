import { useCallback, useEffect, useState } from 'react';
import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useSearchParams } from 'react-router-dom';
import { api } from './api';
import { useToast } from '../context/ToastContext';

/** GET with caching. The previous page stays visible while the next one loads. */
export const useApi = (path, params, options = {}) =>
  useQuery({
    queryKey: [path, params ?? null],
    queryFn: () => api.get(path, params),
    placeholderData: keepPreviousData,
    ...options,
  });

/**
 * A write operation. Stock, sales and catalog changes affect many screens, so
 * every cached query is refreshed after a success.
 */
export function useSave(fn, { success, onSuccess, quiet } = {}) {
  const client = useQueryClient();
  const toast = useToast();

  return useMutation({
    mutationFn: fn,
    onSuccess: (data, variables) => {
      client.invalidateQueries();
      if (success) toast.success(typeof success === 'function' ? success(data, variables) : success);
      onSuccess?.(data, variables);
    },
    onError: (error) => {
      if (!quiet) toast.error(error.message);
    },
  });
}

export const useDebounced = (value, delay = 300) => {
  const [debounced, setDebounced] = useState(value);
  useEffect(() => {
    const timer = setTimeout(() => setDebounced(value), delay);
    return () => clearTimeout(timer);
  }, [value, delay]);
  return debounced;
};

/** List filters kept in the URL so they survive reloads and back navigation. */
export function useFilters(defaults = {}) {
  const [params, setParams] = useSearchParams();
  const filters = { ...defaults, ...Object.fromEntries(params.entries()) };

  const setFilters = useCallback(
    (changes) => {
      setParams(
        (current) => {
          const next = new URLSearchParams(current);
          // Changing a filter returns to the first page.
          if (!('page' in changes)) next.delete('page');
          Object.entries(changes).forEach(([key, value]) => {
            if (value === '' || value === undefined || value === null) next.delete(key);
            else next.set(key, value);
          });
          return next;
        },
        { replace: true },
      );
    },
    [setParams],
  );

  return [filters, setFilters];
}

/** Form state with server side validation messages. */
export function useForm(initial) {
  const [values, setValues] = useState(initial);
  const [errors, setErrors] = useState({});

  const set = (key, value) => {
    setValues((current) => ({ ...current, [key]: value }));
    setErrors((current) => (current[key] ? { ...current, [key]: undefined } : current));
  };

  /** Props for text, number, date and select inputs. */
  const bind = (key) => ({
    name: key,
    value: values[key] ?? '',
    onChange: (event) => set(key, event.target.value),
  });

  const check = (key) => ({
    name: key,
    checked: Boolean(values[key]),
    onChange: (event) => set(key, event.target.checked),
  });

  const fail = (error) => setErrors(error.errors || {});
  const error = (key) => errors[key]?.[0];

  return { values, setValues, set, bind, check, errors, error, fail };
}
