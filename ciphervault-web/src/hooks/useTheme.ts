import { useCallback, useEffect, useState } from 'react'

const STORAGE_KEY = 'ciphervault-theme'

function getInitialIsDark(): boolean {
  if (typeof document !== 'undefined') {
    return document.documentElement.classList.contains('dark')
  }
  return false
}

export function useTheme() {
  const [isDark, setIsDark] = useState<boolean>(getInitialIsDark)

  useEffect(() => {
    document.documentElement.classList.toggle('dark', isDark)
    try {
      localStorage.setItem(STORAGE_KEY, isDark ? 'dark' : 'light')
    } catch {
      // Ignore storage errors in private browsing.
    }
  }, [isDark])

  const toggleTheme = useCallback(() => {
    setIsDark((current) => !current)
  }, [])

  return { isDark, toggleTheme }
}
