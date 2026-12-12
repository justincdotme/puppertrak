import { render, screen, waitFor } from '@testing-library/react'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { MemoryRouter } from 'react-router-dom'
import React from 'react'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { HealthNoteSheet } from './health-note-sheet'
import { NotificationProvider } from '@/components/app/notifications'
import type { HealthNote } from '@/api/types'

const BACKDATED_NOTE: HealthNote = {
  id: 1,
  dog_id: 1,
  occurred_at: '2026-09-05T12:30:00-07:00',
  title: 'Upset stomach',
  body: 'Vomited after dinner',
}

function renderSheet(note?: HealthNote) {
  const queryClient = new QueryClient({ defaultOptions: { queries: { retry: false } } })
  return render(
    React.createElement(
      QueryClientProvider,
      { client: queryClient },
      React.createElement(
        NotificationProvider,
        null,
        React.createElement(
          MemoryRouter,
          null,
          React.createElement(HealthNoteSheet, {
            open: true,
            onOpenChange: vi.fn(),
            dogId: 1,
            note,
          })
        )
      )
    )
  )
}

async function whenInput(): Promise<HTMLInputElement> {
  return await waitFor(() => screen.getByLabelText('When') as HTMLInputElement)
}

describe('HealthNoteSheet', () => {
  afterEach(() => {
    vi.useRealTimers()
  })

  it('seeds the event time from the note being edited', async () => {
    renderSheet(BACKDATED_NOTE)

    const input = await whenInput()

    expect(input.value).toBe('2026-09-05T12:30')
  })

  it('defaults the event time to now in the app timezone', async () => {
    vi.useFakeTimers({ shouldAdvanceTime: true, now: new Date('2026-09-07T15:15:00Z') })
    renderSheet()

    expect((await whenInput()).value).toBe('2026-09-07T08:15')
  })
})
