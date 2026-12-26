import { Link } from '@inertiajs/react';
import Legal, { Todo } from '@/components/legal';

export default function Terms() {
    return (
        <Legal
            title="Conditions d’utilisation"
            intro="Les règles d’usage d’ATAABA TechCare, pour les ateliers abonnés et leurs clients."
            sections={[
                {
                    id: 'service',
                    title: 'Le service',
                    body: (
                        <>
                            <p>
                                ATAABA TechCare est un logiciel en ligne de
                                suivi du service après-vente : demandes, devis,
                                interventions, caisse, stock et contrats.
                            </p>
                            <p>
                                La réparation elle-même, ses prix, ses délais et
                                sa garantie relèvent de l’atelier, pas de la
                                plateforme.
                            </p>
                        </>
                    ),
                },
                {
                    id: 'comptes',
                    title: 'Les comptes',
                    body: (
                        <ul>
                            <li>
                                Chaque personne a son propre compte et garde son
                                mot de passe pour elle.
                            </li>
                            <li>
                                L’administrateur de l’atelier crée les comptes
                                et retire ceux qui ne doivent plus servir.
                            </li>
                            <li>
                                Les clients n’ont pas de compte : ils suivent
                                leur dossier par un lien ou un code envoyé par
                                e-mail.
                            </li>
                        </ul>
                    ),
                },
                {
                    id: 'usage',
                    title: 'Ce qui est interdit',
                    body: (
                        <p>
                            Envoyer des contenus illégaux, enregistrer des
                            personnes sans leur accord, tenter d’accéder aux
                            données d’une autre entreprise ou perturber le
                            service.
                        </p>
                    ),
                },
                {
                    id: 'abonnement',
                    title: 'Abonnement',
                    body: (
                        <>
                            <p>
                                En cas de suspension, les données restent
                                consultables et exportables. Elles ne sont pas
                                supprimées.
                            </p>
                            <p>
                                <Todo>
                                    formules, prix, durée d’essai, facturation,
                                    résiliation et sort des données après le
                                    départ
                                </Todo>
                            </p>
                        </>
                    ),
                },
                {
                    id: 'donnees',
                    title: 'Vos données',
                    body: (
                        <p>
                            Les données saisies par un atelier lui
                            appartiennent. Leur traitement est décrit dans la
                            page{' '}
                            <Link href="/confidentialite" className="underline">
                                Confidentialité
                            </Link>
                            .
                        </p>
                    ),
                },
                {
                    id: 'responsabilite',
                    title: 'Responsabilités et litiges',
                    body: (
                        <p>
                            <Todo>
                                engagement de disponibilité, limites de
                                responsabilité, droit applicable et tribunal
                                compétent
                            </Todo>
                        </p>
                    ),
                },
            ]}
        />
    );
}
