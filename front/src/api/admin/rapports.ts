import api from '@/lib/axios'
import type {
  AdminReportAlerte,
  AdminReportAnalytics,
  AdminReportCatalog,
  AdminReportClients,
  AdminReportCommandes,
  AdminReportDashboard,
  AdminReportFinancier,
  AdminReportPerformanceProduits,
  AdminReportProduits,
  AdminReportVentes,
} from '@/types/admin'

export interface ReportPeriodParams {
  periode?: string
  date_debut?: string
  date_fin?: string
}

export interface ComportementReport {
  resume: {
    visiteurs_uniques: number
    vues_produits: number
    ajouts_panier: number
    debuts_paiement: number
    achats: number
  }
  entonnoir: Array<{ etape: string; valeur: number; taux_depuis_precedent: number | null }>
  produits_performance: Array<{
    produit_id: number
    nom: string
    vues: number
    ajouts_panier: number
    achats: number
    taux_conversion: number
  }>
  recherches_frequentes: Array<{ terme: string; total: number }>
  recherches_sans_resultat: Array<{ terme: string; total: number }>
  top_categories: Array<{ nom: string; vues: number }>
  echecs_paiement: Array<{ methode: string; total: number }>
  relances_panier?: RelancesPanierStats
}

export interface RelancesPanierStats {
  active: boolean
  envoyees: number
  paniers_recuperes: number
  ca_recupere: number
  dernieres: Array<{
    client: string
    etape: number
    nombre_articles: number
    montant_panier: number
    envoye_at: string | null
    recupere: boolean
  }>
}

export const rapportsAdminApi = {
  catalog: () =>
    api.get<{ success: boolean; data: AdminReportCatalog }>('/api/admin/rapports'),

  dashboard: () =>
    api.get<{ success: boolean; data: AdminReportDashboard }>('/api/admin/rapports/dashboard'),

  alertes: () =>
    api.get<{ success: boolean; data: AdminReportAlerte[] }>('/api/admin/rapports/alertes'),

  tendances: (params?: { type?: string } & ReportPeriodParams) =>
    api.get<{ success: boolean; data: { evolution: Array<{ periode: string; chiffre_affaires: number; nombre_commandes: number }> } }>(
      '/api/admin/rapports/tendances',
      { params },
    ),

  ventes: (params?: ReportPeriodParams & { group_by?: 'day' | 'week' | 'month' | 'year' }) =>
    api.get<{ success: boolean; data: AdminReportVentes }>('/api/admin/rapports/ventes', { params }),

  produits: (params?: ReportPeriodParams & { limit?: number }) =>
    api.get<{ success: boolean; data: AdminReportProduits }>('/api/admin/rapports/produits', { params }),

  clients: (params?: ReportPeriodParams) =>
    api.get<{ success: boolean; data: AdminReportClients }>('/api/admin/rapports/clients', { params }),

  financier: (params?: ReportPeriodParams) =>
    api.get<{ success: boolean; data: AdminReportFinancier }>('/api/admin/rapports/financier', { params }),

  commandes: (params?: ReportPeriodParams & { statut_commande?: string }) =>
    api.get<{ success: boolean; data: AdminReportCommandes }>('/api/admin/rapports/commandes', { params }),

  analytics: (params?: ReportPeriodParams) =>
    api.get<{ success: boolean; data: AdminReportAnalytics }>('/api/admin/rapports/analytics', { params }),

  performanceProduits: (params?: ReportPeriodParams) =>
    api.get<{ success: boolean; data: AdminReportPerformanceProduits }>('/api/admin/rapports/performance-produits', { params }),

  comportement: (params?: ReportPeriodParams) =>
    api.get<{ success: boolean; data: ComportementReport }>('/api/admin/rapports/comportement', { params }),

  export: (payload: { type: string; format: 'excel' | 'csv' | 'pdf' } & ReportPeriodParams) =>
    api.post('/api/admin/rapports/export', payload, { responseType: 'blob' }),

  /** Historique des événements en CSV, identifiants pseudonymisés (analyse hors ligne). */
  exportEvenements: (params?: { date_debut?: string; date_fin?: string }) =>
    api.get<Blob>('/api/admin/exports/evenements', { params, responseType: 'blob', timeout: 300_000 }),

  /** Catalogue (produits + catégories) en CSV, pour relier les événements aux produits. */
  exportCatalogue: () =>
    api.get<Blob>('/api/admin/exports/catalogue', { responseType: 'blob', timeout: 120_000 }),
}
