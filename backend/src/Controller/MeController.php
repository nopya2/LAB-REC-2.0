<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Le compte de la personne connectée : lecture, et modification de son nom ou de son mot de passe (tout rôle). */
#[IsGranted('ROLE_USER')]
final class MeController extends AbstractController
{
    #[Route('/api/me', name: 'me', methods: ['GET'])]
    public function lire(): JsonResponse
    {
        return $this->json($this->profil($this->utilisateur()));
    }

    #[Route('/api/me', name: 'me_modifier', methods: ['PATCH'])]
    public function modifier(Request $request, UserPasswordHasherInterface $hasher, EntityManagerInterface $em): JsonResponse
    {
        $u = $this->utilisateur();
        $corps = json_decode($request->getContent(), true);
        if (!\is_array($corps)) {
            return $this->erreur('Corps JSON attendu.');
        }

        if (\array_key_exists('nom', $corps)) {
            $nom = trim((string) $corps['nom']);
            if ('' === $nom || mb_strlen($nom) > 120) {
                return $this->erreur('Le nom doit faire entre 1 et 120 caractères.');
            }
            $u->setNom($nom);
        }

        $nouveau = (string) ($corps['nouveauMotDePasse'] ?? '');
        if ('' !== $nouveau) {
            if (!$hasher->isPasswordValid($u, (string) ($corps['motDePasseActuel'] ?? ''))) {
                return $this->erreur('Le mot de passe actuel est incorrect.');
            }
            if (mb_strlen($nouveau) < 8) {
                return $this->erreur('Le nouveau mot de passe doit faire au moins 8 caractères.');
            }
            $u->setPassword($hasher->hashPassword($u, $nouveau));
        }

        $em->flush();

        return $this->json($this->profil($u));
    }

    private function utilisateur(): User
    {
        $u = $this->getUser();
        \assert($u instanceof User);

        return $u;
    }

    /** @return array<string, mixed> */
    private function profil(User $u): array
    {
        return ['id' => $u->getId(), 'email' => $u->getEmail(), 'nom' => $u->getNom(), 'roles' => $u->getRoles()];
    }

    private function erreur(string $message): JsonResponse
    {
        return $this->json(['detail' => $message, 'violations' => []], 422);
    }
}
