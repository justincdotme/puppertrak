import { http, HttpResponse } from 'msw'
import mapleHistory from '../fixtures/history/maple-7days.json'

export const historyHandlers = [
  http.get('/api/history', () => HttpResponse.json(mapleHistory)),
  http.get('/api/dogs/:id/history', () => HttpResponse.json(mapleHistory)),
]
