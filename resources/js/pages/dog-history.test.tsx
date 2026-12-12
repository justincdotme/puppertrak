import { render, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { http, HttpResponse } from 'msw'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { MemoryRouter, Route, Routes } from 'react-router-dom'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { DogHistoryPage } from './dog-history'
import { NotificationProvider } from '@/components/app/notifications'
import { server } from '@/test/server'
import createdSupplement from '@/test/fixtures/supplement-logs/created.json'

function renderPage() {
  const queryClient = new QueryClient({ defaultOptions: { queries: { retry: false } } })
  render(
    <QueryClientProvider client={queryClient}>
      <NotificationProvider>
        <MemoryRouter initialEntries={['/dogs/1/history']}>
          <Routes>
            <Route path="/dogs/:id/history" element={<DogHistoryPage />} />
          </Routes>
        </MemoryRouter>
      </NotificationProvider>
    </QueryClientProvider>
  )
}

describe('DogHistoryPage', () => {
  beforeEach(() => {
    vi.useFakeTimers({ shouldAdvanceTime: true })
    vi.setSystemTime(new Date('2026-09-07T12:00:00-07:00'))
  })

  afterEach(() => {
    vi.useRealTimers()
  })

  it('adds a supplement to a past day without asking for the dog', async () => {
    const user = userEvent.setup()
    const bodies: Record<string, unknown>[] = []
    server.use(
      http.post('/api/dogs/1/supplement-logs', async ({ request }) => {
        bodies.push((await request.json()) as Record<string, unknown>)
        return HttpResponse.json(createdSupplement, { status: 201 })
      })
    )

    renderPage()

    const heading = await screen.findByRole(
      'heading',
      { name: 'Saturday, Sep 5' },
      { timeout: 3000 }
    )
    const section = heading.closest('section') as HTMLElement
    await user.click(within(section).getByRole('button', { name: /^Add/ }))

    expect(screen.queryByRole('combobox', { name: 'Dog' })).not.toBeInTheDocument()

    await user.click(await screen.findByRole('button', { name: 'Supplement' }))
    await user.click(await screen.findByRole('button', { name: 'Fish oil' }))
    await user.click(await screen.findByRole('button', { name: 'Confirm' }))

    await waitFor(() => expect(bodies).toHaveLength(1))
    expect(bodies[0]).toMatchObject({ dog_supplement_id: 1, given_at: '2026-09-05T12:00' })
  })

  it('explains a bad range without requesting it', async () => {
    const user = userEvent.setup()
    const requested: string[] = []
    server.use(
      http.get('/api/dogs/1/history', ({ request }) => {
        requested.push(new URL(request.url).search)
        return HttpResponse.json({ data: [] })
      })
    )
    renderPage()
    await waitFor(() => expect(requested).toEqual(['?from=2026-09-01&to=2026-09-07']))

    await user.clear(screen.getByLabelText('To'))

    expect(await screen.findByText(/Pick a start date/)).toBeInTheDocument()
    expect(requested).toHaveLength(1)
  })
})
