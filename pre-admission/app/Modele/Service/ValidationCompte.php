<?php
namespace App\Modele\Service;

use DateTimeImmutable;

/**
 * Contrôles de saisie CÔTÉ SERVEUR de la gestion des comptes (informaticien admin).
 * Chaque méthode renvoie [données nettoyées, erreurs] ; erreurs = [nom du champ => message].
 */
final class ValidationCompte
{
    /** Règle proposée, à confirmer par le Product Owner. */
    public const MOT_DE_PASSE_MIN = 12;

    /**
     * Création d'un compte : fiche Personnel + identifiant + mot de passe + profil.
     *
     * @param int[]    $idsServices      services existants
     * @param string[] $codesProfils     profils existants (habilitation.code_profil)
     * @param string[] $identifiantsPris identifiants déjà utilisés
     */
    public static function creation(array $saisie, array $idsServices, array $codesProfils, array $identifiantsPris, ?DateTimeImmutable $aujourdhui = null): array
    {
        $e = [];
        $d = [];
        $d['nom']      = self::texte($saisie, 'nom', 100, true, $e);
        $d['prenom']   = self::texte($saisie, 'prenom', 100, true, $e);
        $d['fonction'] = self::texte($saisie, 'fonction', 100, false, $e);

        $email = self::texte($saisie, 'email', 100, false, $e);
        if ($email !== null && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $e['email'] = 'Adresse e-mail invalide.';
        }
        $d['email'] = $email;

        $tel = is_string($saisie['telephone'] ?? null) ? preg_replace('/[\s.\-]/', '', $saisie['telephone']) : '';
        if ($tel !== '' && !preg_match('/^0[1-9]\d{8}$/', $tel)) {
            $e['telephone'] = 'Téléphone invalide : 10 chiffres commençant par 0.';
        }
        $d['telephone'] = $tel === '' ? null : $tel;

        $service = is_scalar($saisie['id_service'] ?? null) ? trim((string) $saisie['id_service']) : '';
        if ($service !== '' && (!ctype_digit($service) || !in_array((int) $service, array_map('intval', $idsServices), true))) {
            $e['id_service'] = 'Valeur non proposée dans la liste.';
        }
        $d['id_service'] = ctype_digit($service) ? (int) $service : null;

        $identifiant = is_string($saisie['identifiant'] ?? null) ? strtolower(trim($saisie['identifiant'])) : '';
        if ($identifiant === '') {
            $e['identifiant'] = 'Ce champ est obligatoire.';
        } elseif (!preg_match('/^[a-z0-9][a-z0-9._\-]{2,49}$/', $identifiant)) {
            $e['identifiant'] = 'Identifiant invalide : 3 à 50 caractères (lettres minuscules, chiffres, point, tiret).';
        } elseif (in_array($identifiant, array_map('strtolower', $identifiantsPris), true)) {
            $e['identifiant'] = 'Cet identifiant est déjà utilisé.';
        }
        $d['identifiant'] = $identifiant;

        [$profil, $eProfil] = self::profil($saisie, $codesProfils, $aujourdhui);
        $d += $profil;
        $e += $eProfil;

        [$mdp, $eMdp] = self::motDePasse($saisie);
        $d += $mdp;
        $e += $eMdp;

        return [$d, $e];
    }

    /** Attribution d'un profil, avec une date d'expiration facultative (aujourd'hui ou plus tard). */
    public static function profil(array $saisie, array $codesProfils, ?DateTimeImmutable $aujourdhui = null): array
    {
        $aujourdhui ??= new DateTimeImmutable('today');
        $e = [];
        $profil = is_string($saisie['code_profil'] ?? null) ? trim($saisie['code_profil']) : '';
        if ($profil === '') {
            $e['code_profil'] = 'Ce champ est obligatoire.';
        } elseif (!in_array($profil, $codesProfils, true)) {
            $e['code_profil'] = 'Valeur non proposée dans la liste.';
        }

        $expiration = is_string($saisie['date_expiration'] ?? null) ? trim($saisie['date_expiration']) : '';
        $date = null;
        if ($expiration !== '') {
            $date = DateTimeImmutable::createFromFormat('!Y-m-d', $expiration);
            if ($date === false || $date->format('Y-m-d') !== $expiration) {
                $e['date_expiration'] = 'Date invalide.';
                $date = null;
            } elseif ($date < $aujourdhui) {
                $e['date_expiration'] = 'La date d\'expiration ne peut pas être dans le passé.';
            }
        }
        return [['code_profil' => $profil, 'date_expiration' => $date?->format('Y-m-d')], $e];
    }

    /**
     * Mot de passe saisi deux fois : au moins MOT_DE_PASSE_MIN caractères, une lettre et un chiffre.
     * Il n'est renvoyé que haché : le mot de passe en clair ne sort jamais de cette méthode.
     */
    public static function motDePasse(array $saisie): array
    {
        $e = [];
        $mdp = is_string($saisie['mot_de_passe'] ?? null) ? $saisie['mot_de_passe'] : '';
        $confirmation = is_string($saisie['mot_de_passe_confirmation'] ?? null) ? $saisie['mot_de_passe_confirmation'] : '';
        if ($mdp === '') {
            $e['mot_de_passe'] = 'Ce champ est obligatoire.';
        } elseif (mb_strlen($mdp) < self::MOT_DE_PASSE_MIN || !preg_match('/\pL/u', $mdp) || !preg_match('/\d/', $mdp)) {
            $e['mot_de_passe'] = 'Mot de passe trop faible : ' . self::MOT_DE_PASSE_MIN . ' caractères minimum, avec au moins une lettre et un chiffre.';
        } elseif (!hash_equals($mdp, $confirmation)) {
            $e['mot_de_passe_confirmation'] = 'Les deux mots de passe ne correspondent pas.';
        }
        return [['mot_de_passe_hash' => $e === [] ? password_hash($mdp, PASSWORD_DEFAULT) : null], $e];
    }

    private static function texte(array $saisie, string $cle, int $max, bool $obligatoire, array &$e): ?string
    {
        $valeur = is_string($saisie[$cle] ?? null) ? trim($saisie[$cle]) : '';
        if ($valeur === '') {
            if ($obligatoire) {
                $e[$cle] = 'Ce champ est obligatoire.';
            }
            return null;
        }
        if (mb_strlen($valeur) > $max) {
            $e[$cle] = "Texte trop long : $max caractères maximum.";
        }
        return $valeur;
    }
}
