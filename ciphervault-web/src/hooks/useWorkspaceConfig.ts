import { useCallback, useEffect, useState } from 'react'
import { fetchWorkspaceConfig } from '../lib/api'
import { DEFAULT_WORKSPACE_CONFIG, type WorkspaceConfig } from '../types/encryption'

export type ApiStatus = 'loading' | 'ready' | 'unreachable'

/**
 * Load the server settings once, and expose whether the API answered.
 * Safe defaults are used until it does.
 */
export function useWorkspaceConfig() {
  const [config, setConfig] = useState<WorkspaceConfig>(DEFAULT_WORKSPACE_CONFIG)
  const [apiStatus, setApiStatus] = useState<ApiStatus>('loading')
  const [attempt, setAttempt] = useState(0)

  useEffect(() => {
    const controller = new AbortController()

    fetchWorkspaceConfig(controller.signal)
      .then((serverConfig) => {
        setConfig(serverConfig)
        setApiStatus('ready')
      })
      .catch(() => {
        if (!controller.signal.aborted) {
          setApiStatus('unreachable')
        }
      })

    return () => controller.abort()
  }, [attempt])

  const retry = useCallback(() => {
    setApiStatus('loading')
    setAttempt((current) => current + 1)
  }, [])

  return { config, apiStatus, retry }
}
