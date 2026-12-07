import { useEffect, useMemo, useState } from 'react'
import { AlertTriangle, CheckCircle2, MousePointerClick, RefreshCw, Search, Sparkles } from 'lucide-react'
import {
  recommandationsAdminApi,
  type RecommandationsAdmin,
  type TauxDeClic,
} from '@/api/admin/recommandations'

const LIBELLES: Record<string, string> = {
  itemknn_v1: 'Modèle ItemKNN (vus ensemble)',
  categorie_v1: 'Ancienne règle (même catégorie)',
}

function fmtDate(iso: string) {
  return new Date(iso).toLocaleString('fr-FR', { dateStyle: 'medium', timeStyle: 'short' })
}

function Statut({ data }: { data: RecommandationsAdmin }) {
  if (!data.calcule_le) {
    return (
      <p className="flex items-center gap-2 text-sm text-amber-700">
        <AlertTriangle className="w-4 h-4" /> Aucun calcul pour l'instant : le site affiche la même catégorie.
      </p>
    )
  }
  return data.est_perime ? (
    <p className="flex items-center gap-2 text-sm text-rose-700">
      <AlertTriangle className="w-4 h-4" />
      Dernier calcul le {fmtDate(data.calcule_le)}, plus de {data.fraicheur_heures} h : le site est revenu à la même catégorie.
      Vérifiez la tâche de nuit.
    </p>
  ) : (
    <p className="flex items-center gap-2 text-sm text-emerald-700">
      <CheckCircle2 className="w-4 h-4" /> Actif. Dernier calcul le {fmtDate(data.calcule_le)}.
    </p>
  )
}

function TableauClics({ clics, jours }: { clics: TauxDeClic[]; jours: number }) {
  return (
    <div className="bg-beige-50 border border-beige-300 rounded-2xl p-5 shadow-beige">
      <div className="flex items-start justify-between mb-1">
        <div>
          <p className="text-[11px] font-semibold text-muted uppercase tracking-widest">{jours} derniers jours</p>
          <h3 className="text-base font-serif font-semibold text-ink mt-0.5">Taux de clic « Vous aimerez aussi »</h3>
        </div>
        <MousePointerClick className="w-4 h-4 text-beige-500" strokeWidth={1.5} />
      </div>
      <p className="text-[11.5px] text-muted mb-4 leading-relaxed">
        Clics sur un produit similaire divisés par le nombre de fois où la liste a été vue, selon son origine.
      </p>
      {clics.length === 0 ? (
        <p className="text-xs text-muted">Pas encore d'affichage enregistré.</p>
      ) : (
        <table className="w-full text-sm">
          <thead>
            <tr className="text-[11px] text-muted uppercase tracking-wider border-b border-beige-200">
              <th className="py-2 text-left">Origine</th>
              <th className="py-2 text-right">Affichages</th>
              <th className="py-2 text-right">Clics</th>
              <th className="py-2 text-right">Taux</th>
            </tr>
          </thead>
          <tbody>
            {clics.map((c) => (
              <tr key={c.version} className="border-b border-beige-100 last:border-0">
                <td className="py-2 text-ink">{LIBELLES[c.version] ?? c.version}</td>
                <td className="py-2 text-right">{c.affichages.toLocaleString('fr-FR')}</td>
                <td className="py-2 text-right">{c.clics.toLocaleString('fr-FR')}</td>
                <td className="py-2 text-right font-semibold">{c.taux === null ? '–' : `${c.taux} %`}</td>
              </tr>
            ))}
          </tbody>
        </table>
      )}
    </div>
  )
}

export default function RecommendationsPage() {
  const [data, setData] = useState<RecommandationsAdmin | null>(null)
  const [erreur, setErreur] = useState(false)
  const [chargement, setChargement] = useState(true)
  const [recherche, setRecherche] = useState('')
  const [choisi, setChoisi] = useState<number | null>(null)

  const charger = () => {
    setChargement(true)
    setErreur(false)
    recommandationsAdminApi.liste()
      .then((r) => setData(r.data.data))
      .catch(() => setErreur(true))
      .finally(() => setChargement(false))
  }
  useEffect(charger, [])

  const produits = useMemo(() => {
    const q = recherche.trim().toLowerCase()
    return (data?.produits ?? []).filter((l) => !q || l.produit.nom.toLowerCase().includes(q))
  }, [data, recherche])

  const selection = produits.find((l) => l.produit.id === choisi) ?? produits[0]

  return (
    <div className="space-y-6">
      <div className="flex items-start justify-between gap-4 flex-wrap">
        <div>
          <h1 className="text-2xl font-serif font-bold text-ink">Recommandations</h1>
          <p className="text-sm text-muted mt-1">
            Produits similaires calculés chaque nuit à partir des produits que les visiteurs regardent ensemble.
            Lecture seule.
          </p>
        </div>
        <button
          onClick={charger}
          className="flex items-center gap-2 px-4 py-2 rounded-xl border border-beige-300 text-sm text-ink hover:bg-beige-100"
        >
          <RefreshCw className={`w-4 h-4 ${chargement ? 'animate-spin' : ''}`} /> Actualiser
        </button>
      </div>

      {erreur && <p className="text-sm text-rose-700">Impossible de charger les recommandations.</p>}

      {data && (
        <>
          <div className="grid gap-4 lg:grid-cols-2">
            <div className="bg-beige-50 border border-beige-300 rounded-2xl p-5 shadow-beige space-y-3">
              <div className="flex items-start justify-between">
                <div>
                  <p className="text-[11px] font-semibold text-muted uppercase tracking-widest">Version {data.version}</p>
                  <h3 className="text-base font-serif font-semibold text-ink mt-0.5">Calcul de nuit</h3>
                </div>
                <Sparkles className="w-4 h-4 text-beige-500" strokeWidth={1.5} />
              </div>
              <Statut data={data} />
              <p className="text-sm text-muted">
                {data.nb_produits} produits couverts, {data.nb_voisins} voisins au total.
              </p>
            </div>
            <TableauClics clics={data.clics} jours={data.jours_clics} />
          </div>

          {data.produits.length > 0 && (
            <div className="grid gap-4 lg:grid-cols-[280px_1fr]">
              <div className="bg-beige-50 border border-beige-300 rounded-2xl p-3 shadow-beige">
                <label className="flex items-center gap-2 px-3 py-2 rounded-xl border border-beige-300 bg-white mb-2">
                  <Search className="w-4 h-4 text-muted" />
                  <input
                    value={recherche}
                    onChange={(e) => setRecherche(e.target.value)}
                    placeholder="Chercher un produit"
                    className="w-full bg-transparent text-sm outline-none"
                  />
                </label>
                <ul className="max-h-[520px] overflow-y-auto">
                  {produits.map((l) => (
                    <li key={l.produit.id}>
                      <button
                        onClick={() => setChoisi(l.produit.id)}
                        className={`w-full flex items-center gap-3 px-2 py-2 rounded-xl text-left text-sm ${
                          selection?.produit.id === l.produit.id ? 'bg-beige-200 text-ink' : 'hover:bg-beige-100 text-ink'
                        }`}
                      >
                        <img src={l.produit.image} alt="" className="w-9 h-9 rounded-lg object-cover bg-beige-100" />
                        <span className="truncate">{l.produit.nom}</span>
                      </button>
                    </li>
                  ))}
                </ul>
              </div>

              {selection && (
                <div className="bg-beige-50 border border-beige-300 rounded-2xl p-5 shadow-beige">
                  <p className="text-[11px] font-semibold text-muted uppercase tracking-widest">
                    {selection.produit.categorie ?? 'Sans catégorie'}
                  </p>
                  <h3 className="text-base font-serif font-semibold text-ink mt-0.5 mb-4">
                    Voisins de « {selection.produit.nom} »
                  </h3>
                  <div className="overflow-x-auto">
                    <table className="w-full text-sm">
                      <thead>
                        <tr className="text-[11px] text-muted uppercase tracking-wider border-b border-beige-200">
                          <th className="py-2 text-left">Rang</th>
                          <th className="py-2 text-left">Produit</th>
                          <th className="py-2 text-left">Catégorie</th>
                          <th className="py-2 text-right">Score</th>
                        </tr>
                      </thead>
                      <tbody>
                        {selection.voisins.map((v) => (
                          <tr
                            key={v.produit.id}
                            className={`border-b border-beige-100 last:border-0 ${v.produit.est_visible ? '' : 'opacity-40'}`}
                            title={v.produit.est_visible ? undefined : 'Masqué : le site le saute'}
                          >
                            <td className="py-2 font-semibold text-ink">{v.rang}</td>
                            <td className="py-2">
                              <span className="flex items-center gap-3">
                                <img src={v.produit.image} alt="" className="w-9 h-9 rounded-lg object-cover bg-beige-100" />
                                <span className="text-ink">{v.produit.nom}</span>
                              </span>
                            </td>
                            <td className="py-2">
                              <span className={`text-[11px] px-2 py-0.5 rounded-full ${
                                v.meme_categorie ? 'bg-beige-200 text-ink' : 'bg-emerald-100 text-emerald-800'
                              }`}>
                                {v.meme_categorie ? 'Même catégorie' : `Autre : ${v.produit.categorie ?? '–'}`}
                              </span>
                            </td>
                            <td className="py-2 text-right tabular-nums">{v.score.toFixed(3)}</td>
                          </tr>
                        ))}
                      </tbody>
                    </table>
                  </div>
                  <p className="text-[11.5px] text-muted mt-4 leading-relaxed">
                    Le site affiche les 8 premiers voisins visibles. Le score combine les sessions où les deux produits
                    ont été vus ensemble et la proximité de catégorie.
                  </p>
                </div>
              )}
            </div>
          )}
        </>
      )}
    </div>
  )
}
