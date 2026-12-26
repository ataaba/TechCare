import Legal, { Todo } from '@/components/legal';

export default function Privacy() {
    return (
        <Legal
            title="Confidentialité"
            intro="Quelles informations nous enregistrons, pourquoi, et comment les faire corriger ou effacer."
            sections={[
                {
                    id: 'responsable',
                    title: 'Qui est responsable',
                    body: (
                        <>
                            <p>
                                L’atelier auquel vous confiez votre demande
                                décide de l’usage de vos informations. ATAABA
                                TechCare les conserve et les traite pour son
                                compte.
                            </p>
                            <p>
                                <Todo>
                                    raison sociale d’ATAABA, adresse, numéro
                                    NINEA et personne à contacter
                                </Todo>
                            </p>
                        </>
                    ),
                },
                {
                    id: 'donnees',
                    title: 'Ce que nous enregistrons',
                    body: (
                        <ul>
                            <li>
                                Vos coordonnées : nom, téléphone, e-mail, et
                                l’adresse pour une intervention sur place.
                            </li>
                            <li>
                                Votre demande : appareil, panne décrite, photos
                                et vidéos, messages échangés.
                            </li>
                            <li>
                                Le suivi : devis, factures, paiements, et
                                signatures de dépôt et de remise.
                            </li>
                            <li>
                                Pour les comptes d’équipe : adresse IP,
                                navigateur et journal des actions, pour la
                                sécurité.
                            </li>
                        </ul>
                    ),
                },
                {
                    id: 'usage',
                    title: 'À quoi elles servent',
                    body: (
                        <p>
                            À traiter votre demande, vous informer de son
                            avancement, facturer et appliquer la garantie. Elles
                            ne sont ni vendues ni utilisées pour de la
                            publicité.
                        </p>
                    ),
                },
                {
                    id: 'acces',
                    title: 'Qui peut les voir',
                    body: (
                        <>
                            <p>
                                Les personnes de l’atelier, selon leur métier.
                                Le support de la plateforme n’y accède que si
                                l’atelier ouvre l’accès, pour une durée limitée,
                                et chaque consultation est enregistrée.
                            </p>
                            <p>
                                <Todo>
                                    liste des prestataires (hébergement, envoi
                                    d’e-mails, stockage des fichiers, paiement)
                                    et pays où les données sont conservées
                                </Todo>
                            </p>
                        </>
                    ),
                },
                {
                    id: 'duree',
                    title: 'Combien de temps',
                    body: (
                        <p>
                            <Todo>
                                durée de conservation des dossiers, des photos
                                et des factures
                            </Todo>
                        </p>
                    ),
                },
                {
                    id: 'droits',
                    title: 'Vos droits',
                    body: (
                        <>
                            <p>
                                La loi sénégalaise n° 2008-12 sur les données
                                personnelles vous permet de consulter vos
                                informations, de les faire corriger, de vous
                                opposer à leur usage ou d’en demander
                                l’effacement. Demandez-le à l’atelier qui vous
                                suit.
                            </p>
                            <p>
                                Certaines pièces, comme les factures, doivent
                                être conservées. En cas de désaccord, vous
                                pouvez saisir la Commission de protection des
                                données personnelles (CDP).
                            </p>
                        </>
                    ),
                },
                {
                    id: 'cookies',
                    title: 'Cookies',
                    body: (
                        <p>
                            Uniquement ceux nécessaires au fonctionnement :
                            garder votre connexion, protéger les formulaires et
                            retenir le thème clair ou sombre. Aucun cookie
                            publicitaire ni de mesure d’audience.
                        </p>
                    ),
                },
            ]}
        />
    );
}
