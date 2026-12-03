/** What the controller (core/components/modxnotes/controllers/home.class.php) gives the page */
export interface Config {
  connectorUrl: string
  /** Token of the manager session for the modAuth header */
  auth: string
  permissions: { save: boolean, remove: boolean }
  /** modxNotesItem::COLORS, white is '' */
  colors: string[]
  language: string
  managerUrl: string
  username: string
  /** The time of the page in the MODX time zone, as the notes store it */
  now: string
}

export interface Note {
  /** Key of the card: the id changes when a new note is saved */
  key: string
  /** 0 until a new note is saved */
  id: number
  name: string
  description: string
  color: string
  active: boolean
  user_id: number
  /** Username of the author, null if the user is deleted */
  user: string | null
  created_at: string
}

interface Response<T> {
  success: boolean
  message?: string
  object?: T
  results?: T[]
  total?: number | string
  // Field errors: data in MODX 2, errors in MODX 3
  data?: { id: string, msg: string }[]
  errors?: { id: string, msg: string }[]
}

declare global {
  interface Window {
    modxNotesConfig: Config
    _?: (key: string) => string | undefined
    MODx?: { msg?: { alert: (title: string, text: string) => void } }
    Ext?: { onReady: (fn: () => void) => void, getCmp: (id: string) => { body?: { dom: HTMLElement } } | undefined }
  }
}

export const config = window.modxNotesConfig

/** A string of the modxnotes:default lexicon, which the controller loads into the manager */
export function _(key: string): string {
  return window._?.(key) ?? key
}

function escape(text: string): string {
  const div = document.createElement('div')
  div.textContent = text

  return div.innerHTML
}

function showError(message: string): void {
  if (window.MODx?.msg) {
    window.MODx.msg.alert(_('error'), escape(message))
  } else {
    alert(message)
  }
}

/** Runs a processor of mgr/item/; on failure shows the message of the server and returns null */
export async function request<T>(action: string, params: Record<string, string | number> = {}): Promise<Response<T> | null> {
  const body = new URLSearchParams({ action })
  for (const [key, value] of Object.entries(params)) {
    body.set(key, String(value))
  }
  let message: string
  try {
    const response = await fetch(config.connectorUrl, { method: 'POST', headers: { modAuth: config.auth }, body })
    const text = await response.text()
    let data: Response<T> | null = null
    try {
      data = JSON.parse(text)
    } catch {
      // A PHP error or a proxy page instead of JSON
    }
    if (data?.success && response.ok) {
      return data
    }
    const list = data?.errors?.length ? data.errors : data?.data
    const fields = Array.isArray(list) ? list.map(error => error.msg) : []
    message = [data?.message, ...fields].filter(Boolean).join('\n')
      || `${response.status} ${response.statusText}: ${text.replace(/<[^>]*>/g, ' ').trim().slice(0, 300)}`
  } catch (error) {
    message = String(error)
  }
  showError(message)

  return null
}
