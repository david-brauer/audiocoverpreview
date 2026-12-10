<?php

namespace OCA\AudioCoverPreview\Cron;

use OCA\AudioCoverPreview\Service\DeleteAudioPreviewsService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\QueuedJob;
use Override;

class DeleteAudioPreviewsJob extends QueuedJob
{
    private DeleteAudioPreviewsService $deleteAudioPreviewsService;

    public function __construct(
        ITimeFactory $time,
        DeleteAudioPreviewsService $deleteAudioPreviewsService
    ) {
        $this->deleteAudioPreviewsService = $deleteAudioPreviewsService;
        return parent::__construct($time);
    }

    #[Override]
    protected function run($arguments)
    {
        $this->deleteAudioPreviewsService->deleteAudioPreviews(null);
    }
}
