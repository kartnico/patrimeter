<?php

declare(strict_types=1);

namespace Patrimeter\Controller;

use Patrimeter\Http\ApiReference;
use Patrimeter\Http\PublicUrl;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Reference of the REST API served by the instance (ApiReference), in the language of the page, and the OpenAPI
 * description of each language to download. Pages of the REST API service: 404 while it is disabled (ApiService).
 */
final class ApiReferenceController extends AbstractController
{
    #[Route('/securite/agents-ia/reference-api', name: 'app_security_api_reference', methods: ['GET'])]
    public function reference(Request $request, ApiReference $reference, PublicUrl $urls): Response
    {
        return $this->render('security/api_reference.html.twig', [
            'reference' => $reference->of($request->getLocale(), $urls->base()),
        ]);
    }

    #[Route('/securite/agents-ia/reference-api/openapi.yaml', name: 'app_security_api_description', defaults: ['language' => 'fr'], methods: ['GET'])]
    #[Route('/securite/agents-ia/reference-api/openapi.en.yaml', name: 'app_security_api_description_en', defaults: ['language' => 'en'], methods: ['GET'])]
    public function description(string $language, ApiReference $reference): BinaryFileResponse
    {
        $response = new BinaryFileResponse($reference->file($language), headers: ['Content-Type' => 'application/yaml; charset=utf-8']);
        $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, ApiReference::FILES[$language] ?? ApiReference::FILES['fr']);

        return $response;
    }
}
