<?php

/*
 * This file is part of the Symfony package.
 *
 * (c) Fabien Potencier <fabien@symfony.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace App\Tests\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\TemplateController;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\UriSigner;

/**
 * Anyone who knows kernel.secret can sign a /_fragment URL that names an
 * arbitrary PHP callable as its controller. The application renders its
 * sub-requests inline, so the /_fragment route must not be exposed at all.
 */
final class FragmentRouteTest extends WebTestCase
{
    public function testSignedFragmentUrlDoesNotExecuteArbitraryController(): void
    {
        $client = static::createClient();

        /** @var string $secret */
        $secret = static::getContainer()->getParameter('kernel.secret');
        $path = http_build_query([
            '_controller' => TemplateController::class.'::templateAction',
            'template' => 'blog/about.html.twig',
            '_format' => 'html',
            '_locale' => 'en',
        ]);
        $signedUrl = (new UriSigner($secret))->sign('http://localhost/_fragment?_path='.rawurlencode($path));

        $client->request('GET', $signedUrl);

        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }
}
