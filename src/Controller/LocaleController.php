<?php

declare(strict_types=1);

namespace Patrimeter\Controller;

use Patrimeter\Application\GivenNames;
use Patrimeter\Http\InternalPath;
use Patrimeter\Http\LocalePreference;
use Patrimeter\Security\CurrentUser;
use Patrimeter\Security\Vault\Vault;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Choice of the interface language (form of the header), available without being signed in. In a user's data, the names that
 * Patrimeter gave itself follow (GivenNames).
 */
final class LocaleController extends AbstractController
{
    #[Route('/langue', name: 'app_locale', methods: ['POST'])]
    public function switch(Request $request, CurrentUser $currentUser, Vault $vault, GivenNames $names): Response
    {
        $locale = LocalePreference::requested($request->request->getString('locale'), $request->getLocale());
        $user = $currentUser->authenticated();
        if ($user !== null && $vault->isUnlocked($user->id)) {
            $names->translate($user, $locale);
        }
        $response = new RedirectResponse(InternalPath::sanitize($request->request->getString('_return')), Response::HTTP_SEE_OTHER);
        $response->headers->setCookie(LocalePreference::cookie($locale, $request->isSecure()));

        return $response;
    }
}
