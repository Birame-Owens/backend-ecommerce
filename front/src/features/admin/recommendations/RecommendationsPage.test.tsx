import { describe, it, expect, beforeEach, vi } from 'vitest'
import { screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import RecommendationsPage from './RecommendationsPage'
import { renderWithProviders } from '@/test/renderWithProviders'

const mockListe = vi.fn()

vi.mock('@/api/admin/recommandations', () => ({
  recommandationsAdminApi: { liste: (...args: unknown[]) => mockListe(...args) },
}))

const produit = (id: number, nom: string, categorie: string, est_visible = true) => ({
  id, nom, slug: `p-${id}`, image: '/x.jpg', categorie_id: categorie === 'Robes' ? 1 : 2, categorie, est_visible,
})

function donnees(surcharge = {}) {
  return {
    version: 'itemknn_v1',
    calcule_le: '2026-12-07T03:30:00+00:00',
    fraicheur_heures: 72,
    est_perime: false,
    nb_produits: 2,
    nb_voisins: 3,
    jours_clics: 30,
    clics: [
      { version: 'categorie_v1', affichages: 200, clics: 4, taux: 2 },
      { version: 'itemknn_v1', affichages: 100, clics: 5, taux: 5 },
    ],
    produits: [
      {
        produit: produit(1, 'Robe Wax', 'Robes'),
        voisins: [
          { rang: 1, score: 0.42, meme_categorie: false, produit: produit(2, 'Sac Raphia', 'Sacs') },
          { rang: 2, score: 0.2, meme_categorie: true, produit: produit(3, 'Robe Bazin', 'Robes') },
        ],
      },
      {
        produit: produit(2, 'Sac Raphia', 'Sacs'),
        voisins: [{ rang: 1, score: 0.4, meme_categorie: false, produit: produit(1, 'Robe Wax', 'Robes') }],
      },
    ],
    ...surcharge,
  }
}

describe('RecommendationsPage', () => {
  beforeEach(() => {
    mockListe.mockReset()
    mockListe.mockResolvedValue({ data: { data: donnees() } })
  })

  it('affiche les voisins du premier produit et les taux de clic par origine', async () => {
    renderWithProviders(<RecommendationsPage />)

    expect(await screen.findByText('Voisins de « Robe Wax »')).toBeInTheDocument()
    expect(screen.getByText('0.420')).toBeInTheDocument()
    expect(screen.getByText('Autre : Sacs')).toBeInTheDocument()
    expect(screen.getByText('Même catégorie')).toBeInTheDocument()
    expect(screen.getByText('Modèle ItemKNN (vus ensemble)')).toBeInTheDocument()
    expect(screen.getByText('5 %')).toBeInTheDocument()
  })

  it('la recherche filtre la liste et un clic change de produit', async () => {
    renderWithProviders(<RecommendationsPage />)
    await screen.findByText('Voisins de « Robe Wax »')

    await userEvent.type(screen.getByPlaceholderText('Chercher un produit'), 'sac')
    await userEvent.click(screen.getByRole('button', { name: 'Sac Raphia' }))

    expect(await screen.findByText('Voisins de « Sac Raphia »')).toBeInTheDocument()
  })

  it('signale un calcul périmé', async () => {
    mockListe.mockResolvedValue({ data: { data: donnees({ est_perime: true }) } })
    renderWithProviders(<RecommendationsPage />)

    await waitFor(() => expect(screen.getByText(/Vérifiez la tâche de nuit/)).toBeInTheDocument())
  })
})
