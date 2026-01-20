<?php
/**
 * Dovecot App Passwords - French localization
 */

$labels = array();

// Menu/Tab
$labels['apppasswords'] = 'Mots de passe d\'application';

// Form labels
$labels['name'] = 'Nom';
$labels['name_placeholder'] = 'ex: Thunderbird, iPhone Mail';

// Buttons
$labels['create_button'] = 'Créer un mot de passe';
$labels['delete'] = 'Supprimer';
$labels['cancel'] = 'Annuler';
$labels['save'] = 'Enregistrer';
$labels['done'] = 'Terminé';
$labels['copy_password'] = 'Copier dans le presse-papier';

// Section titles
$labels['create_password'] = 'Créer un mot de passe d\'application';
$labels['new_password_legend'] = 'Nouveau mot de passe d\'application';
$labels['new_password_description'] = 'Les mots de passe d\'application vous permettent de vous connecter à votre messagerie depuis des applications ne prenant pas en charge l\'authentification à deux facteurs. Saisissez un nom descriptif pour vous souvenir de l\'utilisation de ce mot de passe.';
$labels['existing_passwords'] = 'Mots de passe existants';
$labels['password_created_title'] = 'Mot de passe créé';

// Table columns
$labels['col_name'] = 'Nom';
$labels['col_created'] = 'Créé le';

// Messages
$labels['no_passwords'] = 'Aucun mot de passe d\'application configuré.';
$labels['no_passwords_hint'] = 'Cliquez sur Créer pour en ajouter un.';
$labels['password_created_for'] = 'Votre nouveau mot de passe pour "%s" :';
$labels['password_warning'] = 'Assurez-vous de copier ce mot de passe maintenant. Vous ne pourrez plus le voir ensuite !';
$labels['copied'] = 'Mot de passe copié !';
$labels['confirm_delete'] = 'Êtes-vous sûr de vouloir supprimer ce mot de passe ? Les applications l\'utilisant ne pourront plus accéder à votre compte.';

// Status messages
$messages = array();
$messages['password_deleted'] = 'Mot de passe supprimé avec succès.';
$messages['error_name_required'] = 'Veuillez saisir un nom pour le mot de passe.';
$messages['error_duplicate_name'] = 'Un mot de passe d\'application avec ce nom existe déjà.';
$messages['error_creating'] = 'Échec de la création du mot de passe. Veuillez réessayer.';
$messages['error_deleting'] = 'Échec de la suppression du mot de passe. Veuillez réessayer.';
$messages['error_no_insert_query'] =  'Requête d\'insertion non configurée.';
$messages['error_no_delete_query'] = 'Requête de suppression non configurée.';
$messages['error_database'] = 'Une erreur de base de données est survenue. Veuillez réessayer plus tard.';
