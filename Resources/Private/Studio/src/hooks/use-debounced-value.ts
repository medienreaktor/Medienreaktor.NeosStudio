import { useEffect, useState } from 'react'

/**
 * `value` once it has stopped changing for `delay` ms, the one before until
 * then - e.g. a search term, so a request goes out when the typing pauses
 * instead of on every keystroke. The first render returns `value` itself.
 */
export function useDebouncedValue<T>(value: T, delay: number): T {
  const [debounced, setDebounced] = useState(value)
  useEffect(() => {
    const timer = setTimeout(() => setDebounced(value), delay)
    return () => clearTimeout(timer)
  }, [value, delay])
  return debounced
}
