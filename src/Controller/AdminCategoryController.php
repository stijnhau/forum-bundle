<?php

declare(strict_types=1);

namespace Stijnhau\ForumBundle\Controller;

use Stijnhau\ForumBundle\Exception\ForumException;
use Stijnhau\ForumBundle\Form\CategoryType;
use Stijnhau\ForumBundle\Service\CategoryAdmin;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The ready-made forum admin (stijnhau_forum.ui): the public categories.
 * Import with
 *
 *     stijnhau_forum_admin:
 *         resource: '@StijnhauForumBundle/config/routes_admin.php'
 *         prefix: /admin/forum
 *
 * Every page requires stijnhau_forum.ui.admin_role.
 */
final class AdminCategoryController extends AbstractController
{
    public function __construct(
        private readonly CategoryAdmin $categories,
        private readonly string $adminRole,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('', name: 'stijnhau_forum_admin_categories', methods: ['GET', 'POST'])]
    public function index(Request $request): Response
    {
        $this->denyAccessUnlessGranted($this->adminRole);

        $form = $this->createForm(CategoryType::class)->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $this->categories->create(...$this->input($form));
                $this->flash('flash.category_created');

                return $this->redirectToRoute('stijnhau_forum_admin_categories', [], 303);
            } catch (ForumException $e) {
                $form->addError(new FormError($e->trans($this->translator)));
            }
        }

        return $this->render('@StijnhauForum/admin/categories.html.twig', [
            'categories' => $this->categories->list(),
            'form' => $form,
        ], new Response(status: $form->isSubmitted() ? 422 : 200));
    }

    #[Route('/{id<\d+>}/edit', name: 'stijnhau_forum_admin_category_edit', methods: ['GET', 'POST'])]
    public function edit(int $id, Request $request): Response
    {
        $this->denyAccessUnlessGranted($this->adminRole);
        $category = $this->categories->find($id) ?? throw $this->createNotFoundException();

        $form = $this->createForm(CategoryType::class, [
            'name' => $category->getName(),
            'description' => $category->getDescription(),
            'position' => $category->getPosition(),
        ])->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $this->categories->update($category, ...$this->input($form));
                $this->flash('flash.category_updated');

                return $this->redirectToRoute('stijnhau_forum_admin_categories', [], 303);
            } catch (ForumException $e) {
                $form->addError(new FormError($e->trans($this->translator)));
            }
        }

        return $this->render('@StijnhauForum/admin/category_edit.html.twig', [
            'category' => $category,
            'form' => $form,
        ], new Response(status: $form->isSubmitted() ? 422 : 200));
    }

    #[Route('/{id<\d+>}/move/{direction<up|down>}', name: 'stijnhau_forum_admin_category_move', methods: ['POST'])]
    public function move(int $id, string $direction, Request $request): Response
    {
        $this->denyAccessUnlessGranted($this->adminRole);
        $category = $this->categories->find($id) ?? throw $this->createNotFoundException();
        $this->assertCsrf($request, 'forum-category-'.$id);

        $this->categories->move($category, 'up' === $direction);

        return $this->redirectToRoute('stijnhau_forum_admin_categories', [], 303);
    }

    #[Route('/{id<\d+>}/delete', name: 'stijnhau_forum_admin_category_delete', methods: ['POST'])]
    public function delete(int $id, Request $request): Response
    {
        $this->denyAccessUnlessGranted($this->adminRole);
        $category = $this->categories->find($id) ?? throw $this->createNotFoundException();
        $this->assertCsrf($request, 'forum-category-'.$id);

        try {
            $this->categories->delete($category);
            $this->flash('flash.category_deleted');
        } catch (ForumException $e) {
            $this->addFlash('error', $e->trans($this->translator));
        }

        return $this->redirectToRoute('stijnhau_forum_admin_categories', [], 303);
    }

    /**
     * @return array{string, string, ?int}
     */
    private function input(FormInterface $form): array
    {
        $position = $form->get('position')->getData();

        return [(string) $form->get('name')->getData(), (string) $form->get('description')->getData(), null === $position ? null : (int) $position];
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
