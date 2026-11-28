<?php

declare(strict_types=1);

namespace Stijnhau\ForumBundle\Controller;

use Stijnhau\ForumBundle\Exception\ForumException;
use Stijnhau\ForumBundle\Form\PostType;
use Stijnhau\ForumBundle\Model\AbstractForumPost;
use Stijnhau\ForumBundle\Model\AbstractForumTopic;
use Stijnhau\ForumBundle\Model\ForumUserInterface;
use Stijnhau\ForumBundle\Query\ForumReader;
use Stijnhau\ForumBundle\Security\ForumPermissions;
use Stijnhau\ForumBundle\Service\Forum;
use Stijnhau\ForumBundle\Service\RichTextSanitizer;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The ready-made, server-rendered forum (stijnhau_forum.ui). Import with
 *
 *     stijnhau_forum:
 *         resource: '@StijnhauForumBundle/config/routes.php'
 *         prefix: /forum
 *
 * Every page needs a logged-in ForumUserInterface. Override any template
 * under templates/bundles/StijnhauForumBundle/ (start with forum/layout.html.twig).
 */
final class ForumController extends AbstractController
{
    public function __construct(
        private readonly ForumReader $reader,
        private readonly Forum $forum,
        private readonly ForumPermissions $permissions,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('', name: 'stijnhau_forum_index', methods: ['GET'])]
    public function index(): Response
    {
        $this->forumUser();

        return $this->render('@StijnhauForum/forum/index.html.twig', [
            'categories' => $this->reader->publicCategorySummaries(),
        ]);
    }

    #[Route('/category/{id<\d+>}', name: 'stijnhau_forum_category', methods: ['GET'])]
    public function category(int $id, Request $request): Response
    {
        $this->forumUser();
        $category = $this->reader->findPublicCategory($id) ?? throw $this->createNotFoundException();

        return $this->render('@StijnhauForum/forum/category.html.twig', [
            'category' => $category,
            'topics' => $this->reader->topicsPage($category, $request->query->getInt('page', 1)),
        ]);
    }

    #[Route('/category/{id<\d+>}/new', name: 'stijnhau_forum_topic_new', methods: ['GET', 'POST'])]
    public function newTopic(int $id, Request $request): Response
    {
        $user = $this->forumUser();
        $category = $this->reader->findPublicCategory($id) ?? throw $this->createNotFoundException();

        $form = $this->createForm(PostType::class, null, ['with_title' => true])->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $topic = $this->forum->startTopic($user, $category, (string) $form->get('title')->getData(), $this->body($form));
                $this->flash('flash.topic_created');

                return $this->redirectToRoute('stijnhau_forum_topic', ['id' => $topic->getId()]);
            } catch (ForumException $e) {
                $form->addError(new FormError($e->trans($this->translator)));
            }
        }

        return $this->render('@StijnhauForum/forum/new_topic.html.twig', [
            'category' => $category,
            'form' => $form,
        ], new Response(status: $form->isSubmitted() ? 422 : 200));
    }

    #[Route('/topic/{id<\d+>}', name: 'stijnhau_forum_topic', methods: ['GET', 'POST'])]
    public function topic(int $id, Request $request): Response
    {
        $user = $this->forumUser();
        $topic = $this->reader->findPublicTopic($id) ?? throw $this->createNotFoundException();

        $form = $this->createForm(PostType::class, null, [
            'action' => $this->generateUrl('stijnhau_forum_topic', ['id' => $id]),
        ])->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $post = $this->forum->reply($user, $topic, $this->body($form));
                $this->flash('flash.reply_posted');

                return $this->redirect($this->topicUrl($topic, $this->reader->lastPage($topic)).'#post-'.$post->getId());
            } catch (ForumException $e) {
                $form->addError(new FormError($e->trans($this->translator)));
            }
        }

        $page = $this->reader->postsPage($topic, $request->query->getInt('page', $form->isSubmitted() ? \PHP_INT_MAX : 1));
        $opening = $this->reader->openingPost($topic);

        return $this->render('@StijnhauForum/forum/topic.html.twig', [
            'topic' => $topic,
            'posts' => $page,
            'opening_post' => $opening,
            'form' => $form,
            'can_delete_topic' => $this->permissions->canDeleteTopic($user, $topic),
            'can_moderate' => $this->permissions->canModerate($user),
            'deletable' => array_map(fn (AbstractForumPost $p) => $p !== $opening && $this->permissions->canDeletePost($user, $p) ? $p->getId() : null, $page->items),
        ], new Response(status: $form->isSubmitted() ? 422 : 200));
    }

    #[Route('/topic/{id<\d+>}/delete', name: 'stijnhau_forum_topic_delete', methods: ['POST'])]
    public function deleteTopic(int $id, Request $request): Response
    {
        $user = $this->forumUser();
        $topic = $this->reader->findPublicTopic($id) ?? throw $this->createNotFoundException();
        $this->assertCsrf($request, 'forum-delete-topic-'.$id);
        $categoryId = $topic->getCategory()->getId();

        try {
            $this->forum->deleteTopic($user, $topic);
            $this->flash('flash.topic_deleted');
        } catch (ForumException $e) {
            $this->addFlash('error', $e->trans($this->translator));

            return $this->redirectToRoute('stijnhau_forum_topic', ['id' => $id]);
        }

        return $this->redirectToRoute('stijnhau_forum_category', ['id' => $categoryId]);
    }

    #[Route('/post/{id<\d+>}/delete', name: 'stijnhau_forum_post_delete', methods: ['POST'])]
    public function deletePost(int $id, Request $request): Response
    {
        $user = $this->forumUser();
        $post = $this->reader->findPublicPost($id) ?? throw $this->createNotFoundException();
        $this->assertCsrf($request, 'forum-delete-post-'.$id);
        $topic = $post->getTopic();

        try {
            $this->forum->deletePost($user, $post);
            $this->flash('flash.post_deleted');
        } catch (ForumException $e) {
            $this->addFlash('error', $e->trans($this->translator));
        }

        return $this->redirect($this->topicUrl($topic, $request->query->getInt('page', 1)));
    }

    #[Route('/post/{id<\d+>}/remove', name: 'stijnhau_forum_post_remove', methods: ['POST'])]
    public function removePost(int $id, Request $request): Response
    {
        $user = $this->forumUser();
        $post = $this->reader->findPublicPost($id) ?? throw $this->createNotFoundException();
        $this->assertCsrf($request, 'forum-remove-post-'.$id);

        try {
            $this->forum->removePost($user, $post);
            $this->flash('flash.post_removed');
        } catch (ForumException $e) {
            $this->addFlash('error', $e->trans($this->translator));
        }

        return $this->redirect($this->topicUrl($post->getTopic(), $request->query->getInt('page', 1)).'#post-'.$id);
    }

    #[Route('/post/{id<\d+>}/edit', name: 'stijnhau_forum_post_edit', methods: ['GET', 'POST'])]
    public function editPost(int $id, Request $request): Response
    {
        $user = $this->forumUser();
        $post = $this->reader->findPublicPost($id) ?? throw $this->createNotFoundException();
        if (!$this->permissions->canModerate($user)) {
            throw $this->createAccessDeniedException();
        }

        $form = $this->createForm(PostType::class, ['body' => $post->getBody()])->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $this->forum->editPost($user, $post, $this->body($form));
                $this->flash('flash.post_edited');

                return $this->redirect($this->topicUrl($post->getTopic(), $request->query->getInt('page', 1)).'#post-'.$id);
            } catch (ForumException $e) {
                $form->addError(new FormError($e->trans($this->translator)));
            }
        }

        return $this->render('@StijnhauForum/forum/edit_post.html.twig', [
            'post' => $post,
            'form' => $form,
        ], new Response(status: $form->isSubmitted() ? 422 : 200));
    }

    private function forumUser(): ForumUserInterface
    {
        $user = $this->getUser();
        if (!$user instanceof ForumUserInterface) {
            throw $this->createAccessDeniedException();
        }

        return $user;
    }

    private function body(FormInterface $form): string
    {
        return RichTextSanitizer::plainTextToHtml((string) $form->get('body')->getData());
    }

    private function topicUrl(AbstractForumTopic $topic, int $page): string
    {
        return $this->generateUrl('stijnhau_forum_topic', $page > 1 ? ['id' => $topic->getId(), 'page' => $page] : ['id' => $topic->getId()]);
    }

    private function flash(string $key): void
    {
        $this->addFlash('success', $this->translator->trans($key, [], ForumException::DOMAIN));
    }

    private function assertCsrf(Request $request, string $id): void
    {
        if (!$this->isCsrfTokenValid($id, (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }
    }
}
