import { apiClient, apiPost } from '@/lib/api-client'
import type {
  GeneratedCredentials,
  NewTemporaryAssistant,
  TemporaryAssistantsData,
} from '../types/temporaryAssistant.types'

interface DataResponse<TData> {
  data: TData
  mensaje?: string
}

const basePath = (examId: number) => `/examenes/${examId}/auxiliares-temporales`

/** Auxiliares temporales de un examen (HU-067): solo el docente dueño del examen los crea y los modifica. */
export const temporaryAssistantService = {
  async list(examId: number, signal?: AbortSignal): Promise<TemporaryAssistantsData> {
    const response = await apiClient<DataResponse<TemporaryAssistantsData>>(basePath(examId), { signal })

    return response.data
  },

  async create(examId: number, input: NewTemporaryAssistant): Promise<GeneratedCredentials> {
    const response = await apiPost<DataResponse<GeneratedCredentials>>(basePath(examId), input)

    return response.data
  },

  async regeneratePassword(examId: number, userId: string): Promise<GeneratedCredentials> {
    const response = await apiPost<DataResponse<GeneratedCredentials>>(
      `${basePath(examId)}/${userId}/regenerar-contrasenia`,
      {}
    )

    return response.data
  },

  async deactivate(examId: number, userId: string): Promise<void> {
    await apiPost<DataResponse<null>>(`${basePath(examId)}/${userId}/desactivar`, {})
  },
}
