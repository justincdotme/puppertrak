import { act, renderHook } from '@testing-library/react'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import React from 'react'
import { describe, expect, it } from 'vitest'
import {
  useCreateDogSupplement,
  useDeleteDogSupplement,
  useUpdateDogSupplement,
} from './use-dog-supplements'
import {
  useArchiveDog,
  useCreateDog,
  useHideDog,
  useUnarchiveDog,
  useUnhideDog,
  useUpdateDog,
} from './use-dogs'
import { useCreateFeedingLog, useDeleteFeedingLog, useUpdateFeedingLog } from './use-feeding-logs'
import {
  useCreateFeedingPlan,
  useDeleteFeedingPlan,
  useUpdateFeedingPlan,
} from './use-feeding-plans'
import { useUpdateFood } from './use-foods'
import { useCreateHealthNote, useDeleteHealthNote, useUpdateHealthNote } from './use-health-notes'
import {
  useCreateSupplementLog,
  useDeleteSupplementLog,
  useUpdateSupplementLog,
} from './use-supplement-logs'
import { useUpdateSupplement } from './use-supplements'

const RANGE = { from: '2026-09-01', to: '2026-09-07' }
const ALL_DOGS = ['history', RANGE]
const ONE_DOG = ['dogs', 1, 'history', RANGE]
const ACTIVE_DOGS = ['dogs', { archived: false }]
const ARCHIVED_DOGS = ['dogs', { archived: true }]

const feeding = { amount: 1, unit: 'cup' }
const dose = { amount_given: 1, unit: 'chew' }

// Each entry returns a function that runs the mutation, so hooks with
// different arguments share one test.
interface MutationCase {
  name: string
  useRun: () => () => Promise<unknown>
}

const assignmentMutations: MutationCase[] = [
  {
    name: 'assigning a supplement',
    useRun: () => {
      const { mutateAsync } = useCreateDogSupplement()
      return () => mutateAsync({ dogId: 1, supplement_id: 1, dose: 1, unit: 'chew' })
    },
  },
  {
    name: 'editing an assignment',
    useRun: () => {
      const { mutateAsync } = useUpdateDogSupplement(2)
      return () => mutateAsync({ dogId: 1, dose: 2 })
    },
  },
  {
    name: 'removing an assignment',
    useRun: () => {
      const { mutateAsync } = useDeleteDogSupplement()
      return () => mutateAsync(2)
    },
  },
]

const feedingPlanMutations: MutationCase[] = [
  {
    name: 'adding a feeding plan',
    useRun: () => {
      const { mutateAsync } = useCreateFeedingPlan(1)
      return () => mutateAsync({ food_id: 1, ...feeding })
    },
  },
  {
    name: 'editing a feeding plan',
    useRun: () => {
      const { mutateAsync } = useUpdateFeedingPlan(1)
      return () => mutateAsync({ amount: 2 })
    },
  },
  {
    name: 'deleting a feeding plan',
    useRun: () => {
      const { mutateAsync } = useDeleteFeedingPlan()
      return () => mutateAsync(1)
    },
  },
]

const mutations: MutationCase[] = [
  {
    name: 'logging a feeding',
    useRun: () => {
      const { mutateAsync } = useCreateFeedingLog()
      return () => mutateAsync({ dogId: 1, payload: feeding })
    },
  },
  {
    name: 'editing a feeding',
    useRun: () => {
      const { mutateAsync } = useUpdateFeedingLog()
      return () => mutateAsync({ id: 5, payload: feeding, dogId: 1 })
    },
  },
  {
    name: 'editing a feeding for an unlisted dog',
    useRun: () => {
      const { mutateAsync } = useUpdateFeedingLog()
      return () => mutateAsync({ id: 5, payload: feeding })
    },
  },
  {
    name: 'deleting a feeding',
    useRun: () => {
      const { mutateAsync } = useDeleteFeedingLog()
      return () => mutateAsync({ id: 5, dogId: 1 })
    },
  },
  {
    name: 'logging a supplement',
    useRun: () => {
      const { mutateAsync } = useCreateSupplementLog()
      return () => mutateAsync({ dogId: 1, payload: dose })
    },
  },
  {
    name: 'editing a supplement log',
    useRun: () => {
      const { mutateAsync } = useUpdateSupplementLog()
      return () => mutateAsync({ id: 2, payload: dose, dogId: 1 })
    },
  },
  {
    name: 'deleting a supplement log',
    useRun: () => {
      const { mutateAsync } = useDeleteSupplementLog()
      return () => mutateAsync({ id: 2, dogId: 1 })
    },
  },
  {
    name: 'adding a note',
    useRun: () => {
      const { mutateAsync } = useCreateHealthNote(1)
      return () => mutateAsync({ body: 'Limping' })
    },
  },
  {
    name: 'editing a note',
    useRun: () => {
      const { mutateAsync } = useUpdateHealthNote(1, 1)
      return () => mutateAsync({ body: 'Limping' })
    },
  },
  {
    name: 'deleting a note',
    useRun: () => {
      const { mutateAsync } = useDeleteHealthNote(1)
      return () => mutateAsync(1)
    },
  },
  {
    name: 'adding a dog',
    useRun: () => {
      const { mutateAsync } = useCreateDog()
      return () => mutateAsync({ name: 'Maple' })
    },
  },
  {
    name: 'editing meal times',
    useRun: () => {
      const { mutateAsync } = useUpdateDog(1)
      return () => mutateAsync({ feed_times: ['07:00'] })
    },
  },
  {
    name: 'archiving a dog',
    useRun: () => {
      const { mutateAsync } = useArchiveDog()
      return () => mutateAsync(1)
    },
  },
  {
    name: 'unarchiving a dog',
    useRun: () => {
      const { mutateAsync } = useUnarchiveDog()
      return () => mutateAsync(1)
    },
  },
  {
    name: 'hiding a dog',
    useRun: () => {
      const { mutateAsync } = useHideDog()
      return () => mutateAsync(1)
    },
  },
  {
    name: 'unhiding a dog',
    useRun: () => {
      const { mutateAsync } = useUnhideDog()
      return () => mutateAsync(1)
    },
  },
  ...assignmentMutations,
  {
    name: 'renaming a food',
    useRun: () => {
      const { mutateAsync } = useUpdateFood(1)
      return () => mutateAsync({ name: 'Salmon kibble' })
    },
  },
  {
    name: 'renaming a supplement',
    useRun: () => {
      const { mutateAsync } = useUpdateSupplement(1)
      return () => mutateAsync({ name: 'Salmon oil' })
    },
  },
]

async function runMutation(queryClient: QueryClient, useRun: MutationCase['useRun']) {
  const { result } = renderHook(() => useRun(), {
    wrapper: ({ children }: { children: React.ReactNode }) =>
      React.createElement(QueryClientProvider, { client: queryClient }, children),
  })
  await act(async () => {
    await result.current()
  })
}

describe('history caches', () => {
  it.each(mutations)('are both refreshed by $name', async ({ useRun }) => {
    const queryClient = new QueryClient()
    queryClient.setQueryData(ALL_DOGS, [])
    queryClient.setQueryData(ONE_DOG, [])

    await runMutation(queryClient, useRun)

    expect(queryClient.getQueryState(ALL_DOGS)?.isInvalidated).toBe(true)
    expect(queryClient.getQueryState(ONE_DOG)?.isInvalidated).toBe(true)
  })
})

// The dog lists carry the usual amounts and supplements that History prefills.
describe('dog list caches', () => {
  it.each([...assignmentMutations, ...feedingPlanMutations])(
    'are refreshed by $name',
    async ({ useRun }) => {
      const queryClient = new QueryClient()
      queryClient.setQueryData(ACTIVE_DOGS, [])
      queryClient.setQueryData(ARCHIVED_DOGS, [])

      await runMutation(queryClient, useRun)

      expect(queryClient.getQueryState(ACTIVE_DOGS)?.isInvalidated).toBe(true)
      expect(queryClient.getQueryState(ARCHIVED_DOGS)?.isInvalidated).toBe(true)
    }
  )
})
