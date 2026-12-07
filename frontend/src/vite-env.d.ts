/// <reference types="vite/client" />

interface ImportMetaEnv {
  readonly VITE_API_URL?: string
  readonly VITE_SUPPORT_EMAIL?: string
  readonly VITE_PUBLIC_APP_URL?: string
  readonly VITE_API_PROXY_TARGET?: string
  readonly VITE_ATTENDANCE_POLL_INTERVAL_MS?: string
}

interface ImportMeta {
  readonly env: ImportMetaEnv
}
