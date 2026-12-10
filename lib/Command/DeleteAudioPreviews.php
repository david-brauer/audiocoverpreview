<?php

declare(strict_types=1);

namespace OCA\AudioCoverPreview\Command;

use OCA\AudioCoverPreview\Service\DeleteAudioPreviewsService;
use OCP\Console\Attribute\AsCommand;
use OCP\Console\ExitCode;
use OCP\Console\IOutput;
use OCP\Console\Verbosity;

#[AsCommand(
    name: 'audiocoverpreview:cleanup-previews',
    description: 'Remove previews generated for audio files',
    help: 'Removes previews generated for audio files. This may take a while dpending on how many previews you have.
           This is useful if you changed settings that require previews to be regenerated.
           This command will not re-generate the previews. They will be automatically re-genrated by Nextcloud when needed.'
)]
class DeleteAudioPreviews
{
    public function __construct(
        private readonly DeleteAudioPreviewsService $deletAudioPreviewService
    ) {
    }

    public function __invoke(IOutput $output): ExitCode
    {
        $errors = $this->deletAudioPreviewService->deleteAudioPreviews($output);
        if (\count($errors) > 0) {
            $output->writeln('Something went wrong removing the preview', Verbosity::Normal);
            foreach ($errors as $error) {
                $output->writeln('Error: '. $error['error']->getMessage(). ' for preview '.$error['preview']->getFileId(), Verbosity::VeryVerbose);
            }
            return ExitCode::Failure;
        }
        return ExitCode::Success;
    }
}
