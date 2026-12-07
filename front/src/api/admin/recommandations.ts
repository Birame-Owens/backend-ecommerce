import api from '@/lib/axios'

export interface ProduitReco {
  id: number
  nom: string
  slug: string
  image: string
  categorie_id: number | null
  categorie: string | null
  est_visible: boolean
}

export interface VoisinReco {
  rang: number
  score: number
  meme_categorie: boolean
  produit: ProduitReco
}

export interface TauxDeClic {
  version: string
  affichages: number
  clics: number
  taux: number | null
}

export interface RecommandationsAdmin {
  version: string
  calcule_le: string | null
  fraicheur_heures: number
  est_perime: boolean
  nb_produits: number
  nb_voisins: number
  jours_clics: number
  clics: TauxDeClic[]
  produits: { produit: ProduitReco; voisins: VoisinReco[] }[]
}

export const recommandationsAdminApi = {
  /** Voisins calculés chaque nuit par le module d'analyse (lecture seule). */
  liste: () =>
    api.get<{ success: boolean; data: RecommandationsAdmin }>('/api/admin/recommandations'),
}
