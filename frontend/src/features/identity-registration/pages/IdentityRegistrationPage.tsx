import { useCallback, useEffect, useState } from 'react'
import { CircleAlert } from 'lucide-react'
import { Navigate, useParams } from 'react-router-dom'
import { LoadingState } from '@/components/common/LoadingState'
import { Alert, AlertDescription } from '@/components/ui/alert'
import { Button } from '@/components/ui/button'
import { Spinner } from '@/components/ui/spinner'
import { ApiError } from '@/lib/api-client'
import { IdentityRegistrationForm, type IdentityFormValues } from '../components/IdentityRegistrationForm'
import { IdentityRegistrationLayout } from '../components/IdentityRegistrationLayout'
import { IdentityReview } from '../components/IdentityReview'
import { IdentityStatusScreen, type IdentityStatusKind } from '../components/IdentityStatusScreen'
import { canonicalCi, formatDateTime } from '../lib/identityValidation'
import { hideTokenFromAddressBar } from '../lib/addressBar'
import { openIdentityLink, submitIdentityRegistration } from '../services/identityRegistrationService'
import type { IdentityField, IdentityFieldErrors, IdentityLinkInfo } from '../types/identityRegistration.types'

/** Ruta pública del enlace que recibe el estudiante por correo (HU-070). */
export const IDENTITY_REGISTRATION_BASE_PATH = '/registro-identidad'
export const IDENTITY_REGISTRATION_PATH = `${IDENTITY_REGISTRATION_BASE_PATH}/:token`

const LOGIN_PATH = '/login'
const TOKEN_PATTERN = /^[A-Za-z0-9_-]{43}$/
const FIELDS: IdentityField[] = ['confirmacion', 'ci_numero', 'ci_complemento', 'foto']

const NETWORK_FAILURE = 'No se pudo enviar. Revise su conexión e intente de nuevo; sus datos siguen aquí.'
const SERVER_FAILURE = 'No se pudo guardar su registro. Intente de nuevo en unos minutos.'
const TOO_LARGE_FAILURE = 'La foto pesa demasiado para el servidor. Tome otra en el modo normal de la cámara.'
const LOAD_FAILURE ='No se pudo abrir el enlace. Revise su conexión y recargue la página.'

type ValidLink = Extract<IdentityLinkInfo, { estado: 'VIGENTE' }>

type PageState =
  | { kind: 'cargando' }
  | { kind: 'login' }
  | { kind: 'error-carga' }
  | { kind: 'captura'; link: ValidLink }
  | { kind: 'verificacion'; link: ValidLink }
  | { kind: 'recibido'; link: ValidLink }
  | { kind: 'final'; screen: IdentityStatusKind; sentAt?: string }

/** Sin token (p. ej. tras recargar la página) se pide abrir de nuevo el enlace; con un token mal formado, al login. */
function initialState(token: string): PageState {
  if (token === '') return { kind: 'final', screen: 'sin-enlace' }

  return TOKEN_PATTERN.test(token) ? { kind: 'cargando' } : { kind: 'login' }
}

/** El token nunca sale hacia otro sitio en la cabecera Referer (además de la cabecera del servidor). */
function useNoReferrer() {
  useEffect(() => {
    const meta = document.createElement('meta')
    meta.name = 'referrer'
    meta.content = 'no-referrer'
    document.head.appendChild(meta)

    return () => {
      meta.remove()
    }
  }, [])
}

/** Dirección local de un archivo, que se libera al cambiar o al salir. */
function useObjectUrl(source: File | null): string | null {
  const [url, setUrl] = useState<string | null>(null)

  useEffect(() => {
    if (!source) {
      setUrl(null)

      return undefined
    }

    const created = URL.createObjectURL(source)
    setUrl(created)

    return () => URL.revokeObjectURL(created)
  }, [source])

  return url
}

function fieldErrorsFrom(error: ApiError): IdentityFieldErrors {
  const result: IdentityFieldErrors = {}

  for (const field of FIELDS) {
    const message = error.errors[field]?.[0]
    if (message) result[field] = message
  }

  return result
}

/**
 * HU-069 · Registrar identidad estudiantil. Vista propia y pública, sin menú. Tres pasos: captura, verificación
 * y confirmación; solo «Confirmar y enviar» guarda.
 *
 * - Token mal formado o inexistente (404): al login, sin mostrar nada (CA-2).
 * - Sin token en la dirección (p. ej. tras recargar, cuando se quitó de la barra): mensaje público en esta misma
 *   página que pide abrir de nuevo el enlace del correo.
 * - Vencido, revocado o con error de envío: «El enlace ya venció» (CA-3), también si vence con el formulario abierto.
 * - Usado: «Registro ya completado» con la fecha de envío; nunca el CI ni la foto (CA-11, RNF-08).
 * - El token se quita de la barra de direcciones al abrir (no queda en el historial ni en lo que se copie); la
 *   página lo conserva en memoria para sus peticiones.
 */
export function IdentityRegistrationPage() {
  const { token: routeToken = '' } = useParams<{ token: string }>()
  const [token] = useState(routeToken)
  const [state, setState] = useState<PageState>(() =>
    initialState(token)
  )
  const [draft, setDraft] = useState<IdentityFormValues | null>(null)
  const [submitting, setSubmitting] = useState(false)
  const [serverErrors, setServerErrors] = useState<IdentityFieldErrors>({})
  const [failure, setFailure] = useState<string | null>(null)

  const draftPhotoUrl = useObjectUrl(draft?.foto ?? null)

  useNoReferrer()

  useEffect(() => {
    hideTokenFromAddressBar(token)
  }, [token])

  useEffect(() => {
    if (token === '') return undefined

    if (!TOKEN_PATTERN.test(token)) {
      setState({ kind: 'login' })

      return undefined
    }

    const controller = new AbortController()

    openIdentityLink(token, controller.signal)
      .then((link) => {
        if (link.estado === 'VIGENTE') {
          setState({ kind: 'captura', link })
        } else if (link.estado === 'USADO') {
          setState({ kind: 'final', screen: 'completado', sentAt: formatDateTime(link.fecha_envio) })
        } else {
          setState({ kind: 'final', screen: 'vencido' })
        }
      })
      .catch((error: unknown) => {
        if (controller.signal.aborted) return
        if (error instanceof ApiError && (error.isNotFound || error.isValidation)) setState({ kind: 'login' })
        else setState({ kind: 'error-carga' })
      })

    return () => controller.abort()
  }, [token])

  const confirm = useCallback(
    async (link: ValidLink, values: IdentityFormValues) => {
      setSubmitting(true)
      setFailure(null)

      try {
        const result = await submitIdentityRegistration({ token, ...values })
        setState(result === 'REGISTRADO' ? { kind: 'recibido', link } : { kind: 'final', screen: 'completado' })
      } catch (error: unknown) {
        if (!(error instanceof ApiError)) {
          setFailure(SERVER_FAILURE)
        } else if (error.isNotFound) {
          setState({ kind: 'login' })
        } else if (error.status === 410) {
          setState({ kind: 'final', screen: 'vencido' })
        } else if (error.isValidation) {
          // Vuelve a la captura con los datos escritos y el error junto a su campo.
          setServerErrors(fieldErrorsFrom(error))
          setState({ kind: 'captura', link })
        } else if (error.status === 413) {
          setFailure(TOO_LARGE_FAILURE)
        } else if (error.isTooManyRequests) {
          setFailure('Demasiados intentos. Espere un minuto e intente de nuevo.')
        } else {
          setFailure(error.isNetworkFailure ? NETWORK_FAILURE : SERVER_FAILURE)
        }
      } finally {
        setSubmitting(false)
      }
    },
    [token]
  )

  if (state.kind === 'login') return <Navigate to={LOGIN_PATH} replace />

  return (
    <IdentityRegistrationLayout>
      {state.kind === 'cargando' ? <LoadingState rows={3} label="Abriendo el enlace" /> : null}

      {state.kind === 'error-carga' ? (
        <p role="alert" className="text-sm text-danger-fg">
          {LOAD_FAILURE}
        </p>
      ) : null}

      {state.kind === 'final' ? <IdentityStatusScreen kind={state.screen} sentAt={state.sentAt} /> : null}

      {state.kind === 'captura' ? (
        <IdentityRegistrationForm
          student={state.link.estudiante}
          period={state.link.periodo}
          expiresAt={state.link.vence_en}
          initial={draft}
          serverErrors={serverErrors}
          onContinue={(values) => {
            setDraft(values)
            setServerErrors({})
            setFailure(null)
            setState({ kind: 'verificacion', link: state.link })
          }}
        />
      ) : null}

      {state.kind === 'verificacion' && draft ? (
        <IdentityReview
          title="Revise sus datos"
          description="Así quedará su registro para este período. Si algo no está bien, vuelva a editar."
          student={state.link.estudiante}
          period={state.link.periodo}
          ci={canonicalCi(draft.ciNumero, draft.ciComplemento)}
          photoUrl={draftPhotoUrl}
        >
          {failure ? (
            <Alert variant="destructive" role="alert">
              <CircleAlert />
              <AlertDescription>{failure}</AlertDescription>
            </Alert>
          ) : null}
          <div className="flex flex-col gap-2 sm:flex-row-reverse">
            <Button
              type="button"
              size="lg"
              className="sm:flex-1"
              disabled={submitting}
              aria-busy={submitting}
              onClick={() => {
                void confirm(state.link, draft)
              }}
            >
              {submitting ? <Spinner data-icon="inline-start" /> : null}
              {submitting ? 'Enviando…' : 'Confirmar y enviar'}
            </Button>
            <Button
              type="button"
              size="lg"
              variant="outline"
              className="sm:flex-1"
              disabled={submitting}
              onClick={() => setState({ kind: 'captura', link: state.link })}
            >
              Volver a editar
            </Button>
          </div>
        </IdentityReview>
      ) : null}

      {state.kind === 'recibido' && draft ? (
        <>
          <IdentityStatusScreen kind="recibido" />
          <IdentityReview
            title="Sus datos registrados"
            student={state.link.estudiante}
            period={state.link.periodo}
            ci={canonicalCi(draft.ciNumero, draft.ciComplemento)}
            photoUrl={draftPhotoUrl}
          />
        </>
      ) : null}
    </IdentityRegistrationLayout>
  )
}
