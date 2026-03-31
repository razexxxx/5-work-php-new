<?php

namespace App\Controller;

use App\Entity\Note;
use App\Repository\NoteRepository;
use Doctrine\ORM\EntityManagerInterface;
use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Validator\Validator\ValidatorInterface;

#[Route('/api/notes')]
final class NoteController extends AbstractController
{
    #[Route('', name: 'note_index', methods: ['GET'])]
    #[OA\Get(
        summary: 'Get notes list',
        parameters: [
            new OA\Parameter(name: 'search', in: 'query', schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'sort', in: 'query', schema: new OA\Schema(type: 'string', default: 'createdAt')),
            new OA\Parameter(name: 'order', in: 'query', schema: new OA\Schema(type: 'string', enum: ['asc', 'desc'], default: 'desc')),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Notes list',
                content: new OA\JsonContent(type: 'array', items: new OA\Items(ref: '#/components/schemas/Note'))
            ),
        ]
    )]
    public function index(Request $request, NoteRepository $noteRepository): JsonResponse
    {
        $notes = $noteRepository->findBySearchAndSort(
            $request->query->get('search'),
            $request->query->get('sort'),
            $request->query->get('order')
        );

        return $this->json(array_map([$this, 'serializeNote'], $notes));
    }

    #[Route('/{id}', name: 'note_show', methods: ['GET'])]
    #[OA\Get(
        summary: 'Get one note',
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Note details',
                content: new OA\JsonContent(ref: '#/components/schemas/Note')
            ),
            new OA\Response(response: 404, description: 'Note not found'),
        ]
    )]
    public function show(int $id, NoteRepository $noteRepository): JsonResponse
    {
        $note = $noteRepository->find($id);
        if ($note === null) {
            return $this->json(['message' => 'Note not found.'], Response::HTTP_NOT_FOUND);
        }

        return $this->json($this->serializeNote($note));
    }

    #[Route('', name: 'note_create', methods: ['POST'])]
    #[OA\Post(
        summary: 'Create note',
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(ref: '#/components/schemas/NoteInput')
        ),
        responses: [
            new OA\Response(
                response: 201,
                description: 'Note created',
                content: new OA\JsonContent(ref: '#/components/schemas/Note')
            ),
            new OA\Response(
                response: 400,
                description: 'Invalid input',
                content: new OA\JsonContent(ref: '#/components/schemas/ValidationError')
            ),
        ]
    )]
    public function create(
        Request $request,
        EntityManagerInterface $entityManager,
        ValidatorInterface $validator
    ): JsonResponse {
        $payload = $this->decodeJson($request);
        if ($payload instanceof JsonResponse) {
            return $payload;
        }

        $note = new Note();
        $this->hydrateNote($note, $payload);

        $errors = $this->validateNote($note, $validator);
        if ($errors !== []) {
            return $this->json(['errors' => $errors], Response::HTTP_BAD_REQUEST);
        }

        $entityManager->persist($note);
        $entityManager->flush();

        return $this->json($this->serializeNote($note), Response::HTTP_CREATED);
    }

    #[Route('/{id}', name: 'note_update', methods: ['PUT'])]
    #[OA\Put(
        summary: 'Update note',
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(ref: '#/components/schemas/NoteInput')
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: 'Note updated',
                content: new OA\JsonContent(ref: '#/components/schemas/Note')
            ),
            new OA\Response(
                response: 400,
                description: 'Invalid input',
                content: new OA\JsonContent(ref: '#/components/schemas/ValidationError')
            ),
            new OA\Response(response: 404, description: 'Note not found'),
        ]
    )]
    public function update(
        int $id,
        Request $request,
        NoteRepository $noteRepository,
        EntityManagerInterface $entityManager,
        ValidatorInterface $validator
    ): JsonResponse {
        $note = $noteRepository->find($id);
        if ($note === null) {
            return $this->json(['message' => 'Note not found.'], Response::HTTP_NOT_FOUND);
        }

        $payload = $this->decodeJson($request);
        if ($payload instanceof JsonResponse) {
            return $payload;
        }

        $this->hydrateNote($note, $payload);

        $errors = $this->validateNote($note, $validator);
        if ($errors !== []) {
            return $this->json(['errors' => $errors], Response::HTTP_BAD_REQUEST);
        }

        $entityManager->flush();

        return $this->json($this->serializeNote($note));
    }

    #[Route('/{id}', name: 'note_delete', methods: ['DELETE'])]
    #[OA\Delete(
        summary: 'Delete note',
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 204, description: 'Note deleted'),
            new OA\Response(response: 404, description: 'Note not found'),
        ]
    )]
    public function delete(int $id, NoteRepository $noteRepository, EntityManagerInterface $entityManager): JsonResponse
    {
        $note = $noteRepository->find($id);
        if ($note === null) {
            return $this->json(['message' => 'Note not found.'], Response::HTTP_NOT_FOUND);
        }

        $entityManager->remove($note);
        $entityManager->flush();

        return new JsonResponse(null, Response::HTTP_NO_CONTENT);
    }

    /**
     * @return array<string, mixed>|JsonResponse
     */
    private function decodeJson(Request $request): array|JsonResponse
    {
        try {
            $payload = json_decode($request->getContent(), true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return $this->json(
                ['errors' => ['body' => ['Invalid JSON body.']]],
                Response::HTTP_BAD_REQUEST
            );
        }

        if (!\is_array($payload)) {
            return $this->json(
                ['errors' => ['body' => ['JSON body must be an object.']]],
                Response::HTTP_BAD_REQUEST
            );
        }

        return $payload;
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function hydrateNote(Note $note, array $payload): void
    {
        $note->setTitle((string) ($payload['title'] ?? ''));
        $note->setContent((string) ($payload['content'] ?? ''));
    }

    /**
     * @return array<string, string[]>
     */
    private function validateNote(Note $note, ValidatorInterface $validator): array
    {
        $violations = $validator->validate($note);
        $errors = [];

        foreach ($violations as $violation) {
            $propertyPath = $violation->getPropertyPath();
            $errors[$propertyPath][] = $violation->getMessage();
        }

        return $errors;
    }

    /**
     * @return array{id: int|null, title: string, content: string, createdAt: string}
     */
    private function serializeNote(Note $note): array
    {
        return [
            'id' => $note->getId(),
            'title' => $note->getTitle(),
            'content' => $note->getContent(),
            'createdAt' => $note->getCreatedAt()->format(\DateTimeInterface::ATOM),
        ];
    }
}
