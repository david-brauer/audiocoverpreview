<?php

declare(strict_types=1);

namespace OCA\AudioCoverPreview\Service;

use OC\Preview\Db\Preview;
use OC\Preview\Db\PreviewMapper;
use OC\Preview\Storage\StorageFactory;
use OCP\Console\IOutput;
use OCP\Console\Verbosity;

class DeleteAudioPreviewsService
{
    private $audioMimetypes = [
        'audio',
        'audio/flac',
        'audio/mp4',
        'audio/mpeg',
        'audio/ogg'
    ];

    private ?IOutput $output;

    public function __construct(
        private readonly StorageFactory $storageFactory,
        private readonly PreviewMapper $previewMapper,
    ) {
    }

    public function deleteAudioPreviews(?IOutput $output): array
    {
        $this->output = $output;
        $previews = $this->previewMapper->getPreviewsForMimeTypes($this->audioMimetypes);
        $errors = [];
        /*@var Preview $preview */
        foreach ($previews as $preview) {
            try {
                $this->storageFactory->deletePreview($preview);
                $this->previewMapper->delete($preview);
                $this->writeToCli('Removing preview: ' . $preview->getFileId(). ' for file: '.$preview->getFileId(), Verbosity::Verbose);
            } catch (\Exception $e) {
                $errors[] = [
                    'error' => $e,
                    'preview' => $preview
                ];
                // Only get the last 1000 errors avoiding out of memory on systems with many preview removal errors
                if (\count($errors) > 1000) {
                    array_shift($errors);
                }
            }
        }
        return $errors;
    }

    private function writeToCli(string $message, Verbosity $verbosity): void
    {
        if ($this->output === null) {
            return;
        }
        $this->output->writeln($message, $verbosity);
    }
}
