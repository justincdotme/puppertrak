import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import type { ReactElement } from 'react'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { FeedSheet } from './feed-sheet'
import { LogEditSheet } from './log-edit-sheet'
import { SupplementSheet } from './supplement-sheet'
import { NotificationProvider } from '@/components/app/notifications'
import { server } from '@/test/server'
import type { FeedingLog, FeedingLogEntry, FeedingPlan, SupplementLog } from '@/api/types'

const plan: FeedingPlan = {
  id: 1,
  dog_id: 1,
  food_id: 1,
  food_name: 'Purina',
  amount: '1.00',
  unit: 'cup',
  notes: null,
}

const todaysFeeding: FeedingLogEntry = {
  log_id: 5,
  logged_at: '2026-09-07T07:05:00-07:00',
  amount: '1.00',
  unit: 'cup',
  food_name: 'Purina',
  skip_reason: null,
  was_skipped: false,
  notes: null,
}

const feeding: FeedingLog = {
  id: 5,
  dog_id: 1,
  food_id: 1,
  food_name: 'Purina',
  amount: '1.00',
  unit: 'cup',
  fed_at: '2026-09-07T07:05:00-07:00',
  feed_time: null,
  was_skipped: false,
  skip_reason: null,
  notes: null,
}

const dose: SupplementLog = {
  id: 2,
  dog_id: 1,
  dog_supplement_id: 1,
  supplement_name: 'Fish oil',
  amount_given: '2.00',
  unit: 'pump',
  given_at: '2026-09-07T07:05:00-07:00',
  was_skipped: false,
  skip_reason: null,
  notes: null,
}

const sheet = { open: true, onOpenChange: vi.fn(), dogId: 1 }

const cases: { name: string; button: string; element: ReactElement }[] = [
  { name: 'a new feeding', button: 'Confirm', element: <FeedSheet {...sheet} plans={[plan]} /> },
  {
    name: "an edit to today's feeding",
    button: 'Save',
    element: <FeedSheet {...sheet} logEntry={todaysFeeding} />,
  },
  { name: 'a new supplement', button: 'Confirm', element: <SupplementSheet {...sheet} /> },
  {
    name: 'an edit to a past feeding',
    button: 'Save',
    element: <LogEditSheet {...sheet} entry={{ type: 'feeding', ...feeding }} />,
  },
  {
    name: 'an edit to a past supplement',
    button: 'Save',
    element: <LogEditSheet {...sheet} entry={{ type: 'supplement', ...dose }} />,
  },
]

describe('a cleared When field', () => {
  afterEach(() => {
    server.events.removeAllListeners()
  })

  // The API reads an empty time as now, which would save the entry on the wrong day.
  it.each(cases)('blocks $name and says why', async ({ button, element }) => {
    const user = userEvent.setup()
    const writes: string[] = []
    server.events.on('request:start', ({ request }) => {
      if (request.method !== 'GET') writes.push(`${request.method} ${request.url}`)
    })
    render(
      <QueryClientProvider client={new QueryClient()}>
        <NotificationProvider>{element}</NotificationProvider>
      </QueryClientProvider>
    )

    await user.clear(await screen.findByLabelText('When'))
    await user.click(screen.getByRole('button', { name: button }))

    expect.soft(screen.queryByText('When did this happen?')).toBeInTheDocument()
    expect(writes).toEqual([])
  })
})
