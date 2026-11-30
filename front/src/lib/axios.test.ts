import type { AxiosAdapter } from 'axios'
import { describe, expect, it } from 'vitest'
import api from './axios'

/** Adaptateur factice : renvoie `data` sans passer par le réseau. */
function repondre(data: unknown): AxiosAdapter {
  return async (config) => ({ data, status: 200, statusText: 'OK', headers: {}, config })
}

describe('intercepteur de réponse', () => {
  it('laisse intact un fichier téléchargé (export CSV)', async () => {
    const csv = new Blob(['visiteur,type\nabc,vue_produit\n'], { type: 'text/csv' })

    const res = await api.get('/api/admin/exports/evenements', {
      responseType: 'blob',
      adapter: repondre(csv),
    })

    expect(res.data).toBeInstanceOf(Blob)
    expect(await (res.data as Blob).text()).toBe('visiteur,type\nabc,vue_produit\n')
  })

  it('retire toujours les adresses localhost des réponses JSON', async () => {
    const res = await api.get('/api/client/products', {
      adapter: repondre({ image: 'http://localhost:8090/storage/a.jpg' }),
    })

    expect(res.data).toEqual({ image: '/storage/a.jpg' })
  })
})
