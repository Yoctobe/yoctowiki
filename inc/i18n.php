<?php
/**
 * Tiny built-in English/French strings (no .mo files to load).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function yw_t( $s ) {
	static $fr = array(
		'Main menu'               => 'Menu principal',
		'Footer menu'             => 'Menu du pied de page',
		'Home'                    => 'Accueil',
		'Search'                  => 'Rechercher',
		'Search this site'        => 'Rechercher sur le site',
		'Breadcrumb'              => 'Fil d’Ariane',
		'%d min read'             => '%d min de lecture',
		'Pages'                   => 'Pages',
		'In this article'         => 'Dans cet article',
		'Topics'                  => 'Thèmes',
		'%d article'              => '%d article',
		'%d articles'             => '%d articles',
		'Previous'                => 'Précédent',
		'Next'                    => 'Suivant',
		'Copy link'               => 'Copier le lien',
		'Copy page as Markdown'   => 'Copier la page en Markdown',
		'Copy code'               => 'Copier le code',
		'Note'                    => 'Note',
		'Tip'                     => 'Conseil',
		'Warning'                 => 'Attention',
		'All topics'              => 'Tous les thèmes',
		'All articles'            => 'Tous les articles',
		'Section navigation order' => 'Ordre de la navigation de rubrique',
		'Skip to content'         => 'Aller au contenu',
		'Switch colour mode'      => 'Changer le mode de couleur',
		'Updated %s'              => 'Mis à jour le %s',
		'By %s'                   => 'Par %s',
		'Categories'              => 'Catégories',
		'Tags'                    => 'Mots-clés',
		'Related articles'        => 'Articles liés',
		'Search results for “%s”' => 'Résultats pour « %s »',
		'Nothing found'           => 'Aucun résultat',
		'Try another search.'     => 'Essayez une autre recherche.',
		'Page not found'          => 'Page introuvable',
		'The page you are looking for does not exist. Try a search.' => 'La page demandée n’existe pas. Essayez une recherche.',
		'Latest articles'         => 'Derniers articles',
		'Browse by topic'         => 'Parcourir par thème',
		'Comments'                => 'Commentaires',
		'Copied'                  => 'Copié',
		'Close'                   => 'Fermer',
		'Promotion'               => 'Promotion',
		'Language'                => 'Langue',
		'Follow us'               => 'Nous suivre',
		'%s followers'            => '%s abonnés',
		'View image larger'       => 'Agrandir l’image',
		'Play video: %s'          => 'Lire la vidéo : %s',
		'Featured video'          => 'Vidéo à la une',
		'Link to this section'    => 'Lien vers cette section',
		'Reading font'            => 'Police de lecture',
		'YouTube, Vimeo or .mp4 link. Shown in place of the featured image, which becomes the poster. Add #portrait for a vertical video.' => 'Lien YouTube, Vimeo ou .mp4. Affiché à la place de l’image à la une, qui sert d’affiche. Ajoutez #portrait pour une vidéo verticale.',
		'Comments are closed.'    => 'Les commentaires sont fermés.',
		'Sign in to comment.'     => 'Connectez-vous pour commenter.',
		'Sign in to comment'      => 'Se connecter pour commenter',
		'Portfolio'               => 'Portfolio',
		'All projects'            => 'Tous les projets',
		'Selected work'           => 'Projets phares',
		'All'                     => 'Tous',
		'More projects'           => 'Autres projets',
		'Role'                    => 'Rôle',
		'Period'                  => 'Période',
		'Platform'                => 'Plateforme',
		'Built with'              => 'Technologies',
		'Visit the product'       => 'Voir le produit',
		'Source code'             => 'Code source',
		'%d project'              => '%d projet',
		'%d projects'             => '%d projets',
		'Notes'                   => 'Notes',
		'Note %s'                 => 'Note %s',
		'Back to the text'        => 'Retour au texte',
		'Brand preset'            => 'Préréglage de marque',
		'Link colour (light mode)' => 'Couleur des liens (mode clair)',
	);
	if ( 0 === strpos( determine_locale(), 'fr' ) && isset( $fr[ $s ] ) ) {
		return $fr[ $s ];
	}
	return $s;
}

/** French puts a space before : ; ? ! — make it non-breaking in titles so the sign never starts a line. */
function yw_fr_spaces( $s ) {
	return 0 === strpos( determine_locale(), 'fr' ) ? preg_replace( '/ ([:;?!»])/u', "\xc2\xa0$1", (string) $s ) : $s;
}
add_filter( 'the_title', 'yw_fr_spaces' );
