import { isAxiosError } from 'axios'

/** Only validation messages are written for users, so any other failure gets the fallback. */
export function validationMessage(error: unknown, fallback: string): string {
  if (isAxiosError<{ message?: string }>(error) && error.response?.status === 422) {
    return error.response.data.message ?? fallback
  }

  return fallback
}
