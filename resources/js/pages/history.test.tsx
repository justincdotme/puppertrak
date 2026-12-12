import { act, render, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { delay, http, HttpResponse } from 'msw'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { MemoryRouter } from 'react-router-dom'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { HistoryPage } from './history'
import { NotificationProvider } from '@/components/app/notifications'
import { server } from '@/test/server'
import archivedDogs from '@/test/fixtures/dogs/archived.json'
import dogList from '@/test/fixtures/dogs/list.json'
import createdFeeding from '@/test/fixtures/feeding-logs/created.json'
import updatedNote from '@/test/fixtures/health-notes/updated.json'
import createdSupplement from '@/test/fixtures/supplement-logs/created.json'

interface Posted {
  url: string
  body: Record<string, unknown>
}

function renderPage() {
  const queryClient = new QueryClient({ defaultOptions: { queries: { retry: false } } })
  render(
    <QueryClientProvider client={queryClient}>
      <NotificationProvider>
        <MemoryRouter>
          <HistoryPage />
        </MemoryRouter>
      </NotificationProvider>
    </QueryClientProvider>
  )
}

function capturePosts(path: string, response: object): Posted[] {
  const posts: Posted[] = []
  server.use(
    http.post(path, async ({ request }) => {
      posts.push({
        url: new URL(request.url).pathname,
        body: (await request.json()) as Record<string, unknown>,
      })
      return HttpResponse.json(response, { status: 201 })
    })
  )
  return posts
}

async function daySection(heading: string): Promise<HTMLElement> {
  const title = await screen.findByRole('heading', { name: heading }, { timeout: 3000 })
  return title.closest('section') as HTMLElement
}

describe('HistoryPage', () => {
  beforeEach(() => {
    vi.useFakeTimers({ shouldAdvanceTime: true })
    vi.setSystemTime(new Date('2026-09-07T12:00:00-07:00'))
  })

  afterEach(() => {
    vi.useRealTimers()
  })

  it('shows logs, skips, notes, unlogged items and empty days', async () => {
    renderPage()

    const yesterday = within(await daySection('Yesterday'))
    expect(yesterday.getByText('SKIPPED')).toBeInTheDocument()
    expect(yesterday.getByText("wouldn't eat")).toBeInTheDocument()
    expect(yesterday.getByText('Upset stomach')).toBeInTheDocument()
    expect(yesterday.getAllByText('NOT LOGGED')).toHaveLength(2)
    expect(yesterday.getAllByText('Maple')).toHaveLength(5)

    const empty = within(await daySection('Saturday, Sep 5'))
    expect(empty.getByText('Nothing logged.')).toBeInTheDocument()
    expect(empty.getByRole('button', { name: /^Add/ })).toBeInTheDocument()
  })

  it('fills in an unlogged meal at its scheduled day and time', async () => {
    const user = userEvent.setup()
    const posts = capturePosts('/api/dogs/:id/feeding-logs', createdFeeding)
    renderPage()

    const yesterday = within(await daySection('Yesterday'))
    await user.click(yesterday.getByRole('button', { name: /5:30 PM.*Meal/ }))
    await user.click(await screen.findByRole('button', { name: 'Confirm' }))

    await waitFor(() => expect(posts).toHaveLength(1))
    expect(posts[0]?.url).toBe('/api/dogs/1/feeding-logs')
    expect(posts[0]?.body).toMatchObject({
      fed_at: '2026-09-06T17:30',
      feed_time: '17:30',
      food_id: 1,
      amount: 1,
      unit: 'cup',
    })
  })

  it('records a skip for an unlogged meal', async () => {
    const user = userEvent.setup()
    const posts = capturePosts('/api/dogs/:id/feeding-logs', createdFeeding)
    renderPage()

    const yesterday = within(await daySection('Yesterday'))
    await user.click(yesterday.getByRole('button', { name: /5:30 PM.*Meal/ }))
    await user.click(await screen.findByRole('switch', { name: /skipped/ }))
    await user.type(screen.getByLabelText('Reason (required)'), 'Slept through dinner')
    await user.click(screen.getByRole('button', { name: 'Confirm' }))

    await waitFor(() => expect(posts).toHaveLength(1))
    expect(posts[0]?.url).toBe('/api/dogs/1/feeding-logs')
    expect(posts[0]?.body).toMatchObject({
      was_skipped: true,
      skip_reason: 'Slept through dinner',
      amount: 0,
      fed_at: '2026-09-06T17:30',
      feed_time: '17:30',
    })
  })

  it('fills in the usual amount for an archived dog, which Add does not offer', async () => {
    const user = userEvent.setup()
    const posts = capturePosts('/api/dogs/:id/feeding-logs', createdFeeding)
    const usualMeal = { id: 8, dog_id: 3, food_id: 2, amount: '0.75', unit: 'scoop', notes: null }
    server.use(
      http.get('/api/dogs', ({ request }) =>
        HttpResponse.json(
          new URL(request.url).searchParams.has('archived')
            ? { data: [{ ...archivedDogs.data[0], feeding_plans: [usualMeal] }] }
            : dogList
        )
      ),
      http.get('/api/history', () =>
        HttpResponse.json({
          data: [
            {
              date: '2026-09-06',
              meal_times: [{ dog_id: 3, times: ['17:00'] }],
              entries: [
                {
                  type: 'unlogged_feeding',
                  dog_id: 3,
                  dog_name: 'Duke',
                  time: '17:00',
                  scheduled_at: '2026-09-06T17:00:00-07:00',
                },
              ],
            },
          ],
        })
      )
    )
    renderPage()

    const yesterday = within(await daySection('Yesterday'))
    await user.click(yesterday.getByRole('button', { name: /5:00 PM.*Duke/ }))
    await user.click(await screen.findByRole('button', { name: 'Confirm' }))

    await waitFor(() => expect(posts).toHaveLength(1))
    expect(posts[0]?.url).toBe('/api/dogs/3/feeding-logs')
    expect(posts[0]?.body).toMatchObject({ food_id: 2, amount: 0.75, unit: 'scoop' })

    await waitFor(() => expect(screen.queryByRole('dialog')).not.toBeInTheDocument())
    await user.click(yesterday.getByRole('button', { name: /^Add/ }))
    await user.click(await screen.findByRole('combobox', { name: 'Dog' }))
    expect(await screen.findByRole('option', { name: 'Maple' })).toBeInTheDocument()
    expect(screen.queryByRole('option', { name: 'Duke' })).not.toBeInTheDocument()
  })

  it('fills in an unlogged supplement that has no set time', async () => {
    const user = userEvent.setup()
    const posts = capturePosts('/api/dogs/:id/supplement-logs', createdSupplement)
    renderPage()

    const yesterday = within(await daySection('Yesterday'))
    await user.click(yesterday.getByRole('button', { name: /Probiotic/ }))
    await user.click(await screen.findByRole('button', { name: 'Confirm' }))

    await waitFor(() => expect(posts).toHaveLength(1))
    expect(posts[0]?.body).toMatchObject({
      dog_supplement_id: 9,
      amount_given: 2,
      unit: 'scoop',
      given_at: '2026-09-06T12:00',
    })
  })

  it('adds a feeding for a chosen meal time on a past day', async () => {
    const user = userEvent.setup()
    const posts = capturePosts('/api/dogs/:id/feeding-logs', createdFeeding)
    renderPage()

    const yesterday = within(await daySection('Yesterday'))
    await user.click(yesterday.getByRole('button', { name: /^Add/ }))
    await user.click(await screen.findByRole('combobox', { name: 'Dog' }))
    await user.click(await screen.findByRole('option', { name: 'Maple' }))
    await user.click(screen.getByRole('button', { name: 'Feeding' }))
    const sheet = within(await screen.findByRole('dialog', { name: 'Log a feeding' }))
    await user.click(sheet.getByText('5:30 PM').closest('button') as HTMLElement)
    await user.click(await screen.findByRole('option', { name: '7:00 AM' }))
    await user.click(screen.getByRole('button', { name: 'Confirm' }))

    await waitFor(() => expect(posts).toHaveLength(1))
    expect(posts[0]?.url).toBe('/api/dogs/1/feeding-logs')
    expect(posts[0]?.body).toMatchObject({ fed_at: '2026-09-06T12:00', feed_time: '07:00' })
  })

  it.each([
    {
      name: "preselects the chosen dog's earliest missed meal",
      missed: [
        { dog_id: 1, dog_name: 'Maple', time: '17:30' },
        { dog_id: 1, dog_name: 'Maple', time: '10:00' },
        { dog_id: 2, dog_name: 'Biscuit', time: '07:00' },
      ],
      feedTime: '10:00',
    },
    {
      name: 'leaves the meal unscheduled when only another dog missed one',
      missed: [{ dog_id: 2, dog_name: 'Biscuit', time: '07:00' }],
      feedTime: null,
    },
  ])('$name', async ({ missed, feedTime }) => {
    const user = userEvent.setup()
    const posts = capturePosts('/api/dogs/:id/feeding-logs', createdFeeding)
    server.use(
      http.get('/api/history', () =>
        HttpResponse.json({
          data: [
            {
              date: '2026-09-06',
              meal_times: [
                { dog_id: 1, times: ['10:00', '17:30'] },
                { dog_id: 2, times: ['07:00'] },
              ],
              entries: missed.map(meal => ({
                type: 'unlogged_feeding',
                scheduled_at: `2026-09-06T${meal.time}:00-07:00`,
                ...meal,
              })),
            },
          ],
        })
      )
    )
    renderPage()

    const yesterday = within(await daySection('Yesterday'))
    await user.click(yesterday.getByRole('button', { name: /^Add/ }))
    await user.click(await screen.findByRole('combobox', { name: 'Dog' }))
    await user.click(await screen.findByRole('option', { name: 'Maple' }))
    await user.click(screen.getByRole('button', { name: 'Feeding' }))
    await user.click(await screen.findByRole('button', { name: 'Confirm' }))

    await waitFor(() => expect(posts).toHaveLength(1))
    expect(posts[0]?.url).toBe('/api/dogs/1/feeding-logs')
    expect(posts[0]?.body).toMatchObject({ fed_at: '2026-09-06T12:00', feed_time: feedTime })
  })

  it.each([
    { form: 'a new supplement', row: /Probiotic/, title: 'Give Probiotic' },
    { form: 'a supplement edit', row: /Cosequin/, title: 'Edit supplement: Cosequin' },
    { form: 'a note edit', row: 'Upset stomach', title: 'Edit health note' },
  ])('names the dog on $form', async ({ row, title }) => {
    const user = userEvent.setup()
    renderPage()

    const yesterday = within(await daySection('Yesterday'))
    const item = yesterday.getByText(row).closest('li') as HTMLElement
    await user.click(within(item).getByRole('button'))

    const sheet = await screen.findByRole('dialog', { name: title })
    expect(sheet).toHaveAccessibleDescription('Maple')
  })

  it('still shows history when the archived dogs cannot be loaded', async () => {
    server.use(
      http.get('/api/dogs', ({ request }) =>
        new URL(request.url).searchParams.has('archived')
          ? new HttpResponse(null, { status: 500 })
          : HttpResponse.json(dogList)
      )
    )
    renderPage()

    const yesterday = within(await daySection('Yesterday'))
    expect(yesterday.getByText('Upset stomach')).toBeInTheDocument()
    expect(screen.queryByText('History could not be loaded.')).not.toBeInTheDocument()
  })

  it('keeps an open form while a failed archived dogs request is retried', async () => {
    const user = userEvent.setup()
    let archivedFailures = 0
    server.use(
      http.get('/api/dogs', async ({ request }) => {
        if (!new URL(request.url).searchParams.has('archived')) return HttpResponse.json(dogList)
        // Slow enough for the page to render while the retry is in flight.
        await delay(200)
        archivedFailures += 1
        return new HttpResponse(null, { status: 500 })
      })
    )
    renderPage()

    const yesterday = within(await daySection('Yesterday'))
    await user.click(yesterday.getByRole('button', { name: /5:30 PM.*Meal/ }))
    await user.type(await screen.findByLabelText('Notes (optional)'), 'Ate slowly')

    act(() => {
      window.dispatchEvent(new Event('visibilitychange'))
    })
    await waitFor(() => expect(archivedFailures).toBe(2))

    expect(screen.getByLabelText('Notes (optional)')).toHaveValue('Ate slowly')
  })

  it('adds an illness note to an empty past day after asking which dog', async () => {
    const user = userEvent.setup()
    const posts = capturePosts('/api/dogs/:id/health-notes', { data: {} })
    renderPage()

    const empty = within(await daySection('Saturday, Sep 5'))
    await user.click(empty.getByRole('button', { name: /^Add/ }))
    expect(screen.queryByRole('button', { name: 'Illness/injury' })).not.toBeInTheDocument()

    await user.click(await screen.findByRole('combobox', { name: 'Dog' }))
    await user.click(await screen.findByRole('option', { name: 'Maple' }))
    await user.click(screen.getByRole('button', { name: 'Illness/injury' }))
    expect(await screen.findByRole('dialog')).toHaveAccessibleDescription('Maple')
    await user.type(screen.getByLabelText('What happened'), 'Limping')
    await user.click(screen.getByRole('button', { name: 'Save note' }))

    await waitFor(() => expect(posts).toHaveLength(1))
    expect(posts[0]?.url).toBe('/api/dogs/1/health-notes')
    expect(posts[0]?.body).toMatchObject({ occurred_at: '2026-09-05T12:00', body: 'Limping' })
  })

  it('edits an illness note from its row', async () => {
    const user = userEvent.setup()
    const updates: { id: string; body: unknown }[] = []
    server.use(
      http.put('/api/health-notes/:id', async ({ params, request }) => {
        updates.push({ id: String(params.id), body: await request.json() })
        return HttpResponse.json(updatedNote)
      })
    )
    renderPage()

    const yesterday = within(await daySection('Yesterday'))
    const row = yesterday.getByText('Upset stomach').closest('li') as HTMLElement
    await user.click(within(row).getByRole('button', { name: 'Edit' }))
    await user.type(await screen.findByLabelText('What happened'), ' and dinner')
    await user.click(screen.getByRole('button', { name: 'Save' }))

    await waitFor(() => expect(updates).toHaveLength(1))
    expect(updates[0]).toEqual({
      id: '1',
      body: {
        occurred_at: '2026-09-06T13:00',
        title: 'Upset stomach',
        body: 'Vomited after lunch and dinner',
      },
    })
  })

  it('explains a bad range without requesting it', async () => {
    const user = userEvent.setup()
    const requested: string[] = []
    server.use(
      http.get('/api/history', ({ request }) => {
        requested.push(new URL(request.url).search)
        return HttpResponse.json({ data: [] })
      })
    )
    renderPage()
    await waitFor(() => expect(requested).toEqual(['?from=2026-09-01&to=2026-09-07']))

    await user.clear(screen.getByLabelText('From'))

    expect(await screen.findByText(/Pick a start date/)).toBeInTheDocument()
    expect(requested).toHaveLength(1)
  })
})
