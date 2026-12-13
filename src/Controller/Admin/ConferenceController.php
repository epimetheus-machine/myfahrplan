<?php

namespace App\Controller\Admin;

use App\Entity\Conference;
use App\Entity\Group;
use App\Entity\ImportStatus;
use App\Entity\ImportTrigger;
use App\Entity\Room;
use App\Entity\User;
use App\Form\ConferenceType;
use App\Form\Model\NewConferenceData;
use App\Form\NewConferenceType;
use App\Repository\ConferenceRepository;
use App\Repository\GroupRepository;
use App\Repository\ScheduleImportRepository;
use App\Repository\TalkRepository;
use App\Schedule\InvalidScheduleException;
use App\Schedule\ScheduleFetchException;
use App\Schedule\ScheduleImporter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

#[IsGranted(User::ROLE_ADMIN)]
#[Route('/admin/conferences')]
final class ConferenceController extends AbstractController
{
    public function __construct(
        private readonly ScheduleImporter $importer,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('', name: 'app_admin_conferences', methods: ['GET'])]
    public function index(ConferenceRepository $conferences, TalkRepository $talks, ScheduleImportRepository $imports): Response
    {
        return $this->render('admin/conferences/index.html.twig', [
            'conferences' => $conferences->findAllOrdered(),
            'talk_counts' => $talks->countScheduledByConference(),
            'latest_imports' => $imports->findLatestPerConference(),
        ]);
    }

    #[Route('/new', name: 'app_admin_conference_new', methods: ['GET', 'POST'])]
    public function new(Request $request, ConferenceRepository $conferences, EntityManagerInterface $entityManager): Response
    {
        $data = new NewConferenceData();
        $form = $this->createForm(NewConferenceType::class, $data);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            if (null !== $data->slug && $conferences->isSlugTaken($data->slug)) {
                $form->get('slug')->addError(new FormError($this->translator->trans('conference.slug.taken', domain: 'validators')));
            } else {
                try {
                    $conference = $this->importer->createConference($data->scheduleUrl, $data->refreshInterval, $data->title, $data->slug, $data->timeZone);
                    foreach ($data->groups as $group) {
                        $group->addConference($conference);
                    }
                    $entityManager->flush();
                    $this->addFlash('success', 'admin.conference.flash.created');

                    return $this->redirectToRoute('app_admin_conference_edit', ['id' => $conference->getId()]);
                } catch (ScheduleFetchException|InvalidScheduleException $e) {
                    $form->get('scheduleUrl')->addError(new FormError($this->translator->trans('admin.conference.import_failed', ['error' => $e->getMessage()])));
                }
            }
        }

        return $this->render('admin/conferences/new.html.twig', [
            'form' => $form,
        ], new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    #[Route('/{id}', name: 'app_admin_conference_edit', requirements: ['id' => '[0-9a-f-]{36}'], methods: ['GET', 'POST'])]
    public function edit(Request $request, Conference $conference, EntityManagerInterface $entityManager, TalkRepository $talks, ScheduleImportRepository $imports, GroupRepository $groups): Response
    {
        $allGroups = $groups->findAllOrderedByName();
        $rooms = $entityManager->getRepository(Room::class)->findBy(['conference' => $conference], ['position' => 'ASC', 'name' => 'ASC']);
        $form = $this->createForm(ConferenceType::class, $conference, [
            'groups' => $allGroups,
            'selected_groups' => $groups->findByConference($conference),
            'rooms' => $rooms,
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            if ($form->has('groups')) {
                /** @var iterable<Group> $selected */
                $selected = $form->get('groups')->getData();
                $selectedIds = [];
                foreach ($selected as $group) {
                    $selectedIds[] = $group->getId()->toRfc4122();
                }
                foreach ($allGroups as $group) {
                    if (\in_array($group->getId()->toRfc4122(), $selectedIds, true)) {
                        $group->addConference($conference);
                    } else {
                        $group->removeConference($conference);
                    }
                }
            }
            if ($form->has('mainStages')) {
                /** @var iterable<Room> $mainStages */
                $mainStages = $form->get('mainStages')->getData();
                $mainStageIds = [];
                foreach ($mainStages as $room) {
                    $mainStageIds[] = $room->getId()->toRfc4122();
                }
                foreach ($rooms as $room) {
                    $room->setMainStage(\in_array($room->getId()->toRfc4122(), $mainStageIds, true));
                }
            }
            $entityManager->flush();
            $this->addFlash('success', 'admin.conference.flash.saved');

            return $this->redirectToRoute('app_admin_conference_edit', ['id' => $conference->getId()]);
        }

        if ($form->isSubmitted()) {
            // Show the stored values outside the form, not the invalid input.
            $entityManager->refresh($conference);
        }

        return $this->render('admin/conferences/edit.html.twig', [
            'conference' => $conference,
            'form' => $form,
            'talk_count' => $talks->countScheduledByConference()[$conference->getId()->toRfc4122()] ?? 0,
            'imports' => $imports->findLatestForConference($conference),
        ], new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    #[Route('/{id}/import', name: 'app_admin_conference_import', requirements: ['id' => '[0-9a-f-]{36}'], methods: ['POST'])]
    #[IsCsrfTokenValid('import-conference')]
    public function import(Conference $conference): Response
    {
        $import = $this->importer->import($conference, ImportTrigger::Manual, force: true);

        if (ImportStatus::Failed === $import->getStatus()) {
            $this->addFlash('danger', $this->translator->trans('admin.conference.import_failed', ['error' => $import->getError()]));
        } else {
            $this->addFlash('success', $this->translator->trans('admin.conference.flash.imported', [
                'created' => $import->getStat('created'),
                'updated' => $import->getStat('updated'),
                'cancelled' => $import->getStat('cancelled'),
                'reactivated' => $import->getStat('reactivated'),
            ]));
        }

        return $this->redirectToRoute('app_admin_conference_edit', ['id' => $conference->getId()]);
    }
}
