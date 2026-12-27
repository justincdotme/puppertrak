import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { describe, expect, it, vi } from 'vitest'
import { ScheduleRow } from './schedule-row'
import type { PortionData } from './schedule-row'

describe('ScheduleRow', () => {
  it('shows the scheduled time in the mono slot with the logged time as a secondary detail', () => {
    render(
      <ScheduleRow
        time="07:00"
        status="fed"
        kind="meal"
        label="7:00 AM — 1 cup Purina"
        sublabel="Logged"
        loggedAt="2026-09-07T07:05:00-07:00"
      />
    )

    expect(screen.getByText('7:00 AM')).toBeInTheDocument()
    expect(screen.getByText('at 7:05 AM')).toBeInTheDocument()
  })

  it('shows the scheduled time even when there is no log yet', () => {
    render(
      <ScheduleRow
        time="18:00"
        status="upcoming"
        kind="meal"
        label="6:00 PM — 1 cup Purina"
        sublabel="Upcoming"
        loggedAt={null}
      />
    )

    expect(screen.getByText('6:00 PM')).toBeInTheDocument()
    expect(screen.queryByText(/^at /)).not.toBeInTheDocument()
  })

  it.each([
    ['meal', '12:30', '12:30 PM meal not recorded'],
    ['dose', '06:00', '6:00 AM dose not recorded'],
    ['dose', null, 'Dose not recorded'],
  ] as const)('labels an unrecorded %s at %s', (kind, time, caption) => {
    render(
      <ScheduleRow
        time={time}
        status="untracked"
        kind={kind}
        label="Row"
        sublabel="Sub"
        loggedAt={null}
      />
    )

    expect(screen.getByText(caption)).toBeInTheDocument()
    expect(screen.queryByText('Not tracked')).not.toBeInTheDocument()
  })

  it('shows an unrecorded row at full strength and keeps it tappable', async () => {
    const onClick = vi.fn()
    const user = userEvent.setup()
    render(
      <ScheduleRow
        time="12:30"
        status="untracked"
        kind="meal"
        label="Row"
        sublabel="Sub"
        loggedAt={null}
        onClick={onClick}
      />
    )

    const row = screen.getByRole('button')
    expect(row.outerHTML).not.toContain('opacity')

    await user.click(row)
    expect(onClick).toHaveBeenCalledTimes(1)
  })

  it('omits the time slot when time is null', () => {
    render(
      <ScheduleRow
        time={null}
        status="due"
        kind="dose"
        label="1.00 chew Cosequin"
        sublabel="Every day"
        loggedAt={null}
      />
    )

    expect(screen.getByText('1.00 chew Cosequin')).toBeInTheDocument()
    expect(screen.getByText('Every day')).toBeInTheDocument()
    expect(screen.queryByText(/AM|PM/)).not.toBeInTheDocument()
  })

  it('renders multiple portions and fires the correct callback when one is tapped', async () => {
    const user = userEvent.setup()
    const onPortionClick = vi.fn()
    const onClick = vi.fn()

    const portions: PortionData[] = [
      {
        logId: 10,
        amount: '0.50',
        unit: 'cup',
        foodName: 'Rice',
        loggedAt: '2026-09-07T07:05:00-07:00',
        wasSkipped: false,
        skipReason: null,
      },
      {
        logId: 11,
        amount: '0.25',
        unit: 'cup',
        foodName: 'Chicken broth',
        loggedAt: '2026-09-07T07:30:00-07:00',
        wasSkipped: false,
        skipReason: null,
      },
    ]

    render(
      <ScheduleRow
        time="07:00"
        status="fed"
        kind="meal"
        label="plan fallback"
        sublabel="Logged"
        loggedAt={null}
        onClick={onClick}
        portions={portions}
        onPortionClick={onPortionClick}
      />
    )

    expect(screen.getByText('0.50 cup Rice')).toBeInTheDocument()
    expect(screen.getByText('0.25 cup Chicken broth')).toBeInTheDocument()
    expect(screen.queryByText('plan fallback')).not.toBeInTheDocument()

    await user.click(screen.getByText('0.25 cup Chicken broth'))
    expect(onPortionClick).toHaveBeenCalledWith(11)
    expect(onClick).not.toHaveBeenCalled()
  })
})
