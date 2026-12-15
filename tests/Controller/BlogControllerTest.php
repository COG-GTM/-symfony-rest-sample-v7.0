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

use App\Entity\Post;
use App\Entity\User;
use App\Pagination\Paginator;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

/**
 * Functional test for the controllers defined inside BlogController.
 *
 * See https://symfony.com/doc/current/testing.html#functional-tests
 *
 * Execute the application tests using this command (requires PHPUnit to be installed):
 *
 *     $ cd your-symfony-project/
 *     $ ./vendor/bin/phpunit
 */
class BlogControllerTest extends WebTestCase
{
    public function testIndex(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/en/blog/');

        $this->assertResponseIsSuccessful();

        $this->assertCount(
            Paginator::PAGE_SIZE,
            $crawler->filter('article.post'),
            'The homepage displays the right number of posts.'
        );
    }

    public function testRss(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/en/blog/rss.xml');

        $this->assertResponseHeaderSame('Content-Type', 'text/xml; charset=UTF-8');

        $this->assertCount(
            Paginator::PAGE_SIZE,
            $crawler->filter('item'),
            'The xml file displays the right number of posts.'
        );
    }

    /**
     * This test changes the database contents by creating a new comment. However,
     * thanks to the DAMADoctrineTestBundle and its PHPUnit listener, all changes
     * to the database are rolled back when this test completes. This means that
     * all the application tests begin with the same database contents.
     */
    public function testNewComment(): void
    {
        $client = static::createClient([], [
            'PHP_AUTH_USER' => 'john_user',
            'PHP_AUTH_PW' => 'kitten',
        ]);
        $client->followRedirects();

        // Find first blog post
        $crawler = $client->request('GET', '/en/blog/');
        $postLink = $crawler->filter('article.post > h2 a')->link();

        $client->click($postLink);
        $crawler = $client->submitForm('Publish comment', [
            'comment[content]' => 'Hi, Symfony!',
        ]);

        $newComment = $crawler->filter('.post-comment')->first()->filter('div > p')->text();

        $this->assertSame('Hi, Symfony!', $newComment);
    }

    public function testAjaxSearch(): void
    {
        $client = static::createClient();
        $client->xmlHttpRequest('GET', '/en/blog/search', ['q' => 'lorem']);

        $results = json_decode($client->getResponse()->getContent(), true);

        $this->assertResponseHeaderSame('Content-Type', 'application/json');
        $this->assertCount(1, $results);
        $this->assertSame('Lorem ipsum dolor sit amet consectetur adipiscing elit', $results[0]['title']);
        $this->assertSame('Jane Doe', $results[0]['author']);
    }

    /**
     * @dataProvider getSearchQueries
     *
     * @param string[] $expectedTitles
     */
    public function testAjaxSearchPublicationFilter(string $query, int $limit, array $expectedTitles): void
    {
        $client = static::createClient();
        $this->createPost('Orchid scheduled', 'orchid-scheduled', '+1 day');
        $this->createPost('Jasmine scheduled', 'jasmine-scheduled', '+2 days');
        $this->createPost('Orchid published', 'orchid-published', '-1 day');
        $this->createPost('Jasmine published', 'jasmine-published', '-2 days');

        $client->xmlHttpRequest('GET', '/en/blog/search', ['q' => $query, 'l' => $limit]);

        $this->assertResponseIsSuccessful();
        $this->assertResponseHeaderSame('Content-Type', 'application/json');
        $results = json_decode($client->getResponse()->getContent() ?: '', true, 512, \JSON_THROW_ON_ERROR);
        if (!\is_array($results)) {
            throw new \UnexpectedValueException('Expected search results to be an array.');
        }
        $this->assertSame($expectedTitles, array_column($results, 'title'));
    }

    /** @return \Generator<string, array{string, int, string[]}> */
    public function getSearchQueries(): \Generator
    {
        yield 'single term' => ['orchid', 10, ['Orchid published']];
        yield 'multiple terms' => ['orchid jasmine', 10, ['Orchid published', 'Jasmine published']];
        yield 'limit' => ['orchid jasmine', 1, ['Orchid published']];
        yield 'ignore short terms' => ['orchid j', 10, ['Orchid published']];
        yield 'only short terms' => ['o j', 10, []];
        yield 'only a scheduled post matches' => ['scheduled', 10, []];
    }

    /**
     * @dataProvider getPostViewers
     */
    public function testUnpublishedPostIsNotPublic(bool $asAuthor): void
    {
        $client = static::createClient();
        $post = $this->createPost('Orchid scheduled', 'orchid-scheduled', '+1 day');

        if ($asAuthor) {
            $client->loginUser($this->getFixtureUser('jane_admin'));
        }

        $client->request('GET', '/en/blog/posts/orchid-scheduled');
        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);

        if ($asAuthor) {
            $client->request('GET', '/en/admin/post/'.$post->getId());
            $this->assertResponseIsSuccessful();
            $this->assertSelectorTextContains('h1', 'Orchid scheduled');
        }
    }

    /** @return \Generator<string, array{bool}> */
    public function getPostViewers(): \Generator
    {
        yield 'anonymous visitor' => [false];
        yield 'admin who authored the post' => [true];
    }

    public function testNewCommentOnUnpublishedPostIsNotAllowed(): void
    {
        $client = static::createClient();
        $this->createPost('Orchid scheduled', 'orchid-scheduled', '+1 day');
        $client->loginUser($this->getFixtureUser('john_user'));

        $client->request('POST', '/en/blog/comment/orchid-scheduled/new', [
            'comment' => ['content' => 'A synthetic test comment.'],
        ]);

        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    private function createPost(string $title, string $slug, string $publishedAt): Post
    {
        $post = new Post();
        $post->setAuthor($this->getFixtureUser('jane_admin'));
        $post->setTitle($title);
        $post->setSlug($slug);
        $post->setSummary('Synthetic post summary.');
        $post->setContent('Synthetic post content.');
        $post->setPublishedAt(new \DateTime($publishedAt));

        /** @var EntityManagerInterface $entityManager */
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $entityManager->persist($post);
        $entityManager->flush();

        return $post;
    }

    private function getFixtureUser(string $username): User
    {
        /** @var UserRepository $users */
        $users = static::getContainer()->get(UserRepository::class);
        $user = $users->findOneBy(['username' => $username]);
        if (!$user instanceof User) {
            throw new \UnexpectedValueException('Missing test user: '.$username);
        }

        return $user;
    }
}
