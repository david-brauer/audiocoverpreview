<?php

namespace OCA\AudioCoverPreview\PreviewProviders;

use OC\Preview\ProviderV2;
use OCA\AudioCoverPreview\Converters\ImagemagickConverter;
use OCA\AudioCoverPreview\Service\SystemInformationService;
use OCA\AudioCoverPreview\SystemCapabilities\FfmpegCapability;
use OCP\AppFramework\Services\IAppConfig;
use OCP\Files\File;
use OCP\Files\FileInfo;
use OCP\IImage;
use OCP\Image;
use Psr\Log\LoggerInterface;

abstract class AbstractAudioPreview extends ProviderV2
{
    protected LoggerInterface $logger;
    protected IAppConfig $config;

    // Skips checks for ffmpeg and imagemagick. Should only be set if you are sure you have everything installed and working
    private bool $skipChecks = false;

    // Max height and width from settings override
    private int $maxHeight = 0;
    private int $maxWidth = 0;

    protected FfmpegCapability $ffmpegCapability;
    protected SystemInformationService $systemInformationService;
    protected ImagemagickConverter $imConverter;


    public function __construct(LoggerInterface $logger, IAppConfig $config)
    {
        $this->logger = $logger;
        $this->config = $config;

        $this->skipChecks = $config->getAppValueBool('skip_checks');
        $this->maxHeight = $config->getAppValueInt('max_height');
        $this->maxWidth = $config->getAppValueInt('max_width');

        $this->systemInformationService = new SystemInformationService($this->skipChecks);
        $this->ffmpegCapability = $this->systemInformationService->getFfmpegCapability();
        $this->imConverter = new ImagemagickConverter($this->skipChecks);
    }

    public function isAvailable(FileInfo $file): bool
    {
        if ($this->ffmpegCapability->hasCapability()) {
            return true;
        }
        $this->logger->warning('ffmpeg not found.Unable to generate preview for ' . $file->getName());
        return false;
    }

    public function getThumbnail(File $file, int $maxX, int $maxY): ?IImage
    {
        // Override sizes if set. 0 means use nextcloud default value
        $maxX = $this->maxWidth > 0 ? $this->maxWidth : $maxX;
        $maxY = $this->maxHeight > 0 ? $this->maxHeight : $maxY;

        $absPath = $this->getLocalFile($file);
        $extension = '.jpg'; // This is fixed by design. ffmpeg seems to only support jpg for images in my testing
        $tmpFilePathNoExt = '/tmp/' . md5($file->getId() . time());
        $tmpFilePath = $tmpFilePathNoExt . $extension;
        $error = shell_exec(
            $this->ffmpegCapability->getBinary() .
            " -y -i " . escapeshellarg($absPath) . " -an -c:v copy -frames:v 1 -update true " . $tmpFilePath . " 2>&1"
        );

        if (!file_exists($tmpFilePath)) {
            // This also happens when no cover is present
            $this->logger->info("Could not generate preview for " . $file->getName() . ". Mybe the file has no cover.", ['extra_context' => $error]);
            return null;
        }

        // Get format and try to re-encode if it is not jpg
        $imExtension = $this->config->getAppValueString('image_format', 'jpg');
        if (!$this->imConverter->isFormatSupported($imExtension)) {
            $imExtension = 'jpg';
        }

        if ($imExtension !== 'jpg') {
            $this->imConverter->setTargetExtension($imExtension);
            if ($this->convertWithImIfPossible($tmpFilePathNoExt)) {
                $image = $this->createImageFromPath($tmpFilePathNoExt . '.' . $imExtension, $maxX, $maxY);
                $this->cleanupTempoarayFile($tmpFilePathNoExt, ['jpg', $imExtension]);
                return $image;
            }
        }

        $image = $this->createImageFromPath($tmpFilePath, $maxX, $maxY);
        // For some reason ffmpeg can ouptut files with the wrong image marker
        // this leads to php-gd not being able to read it. Try fixing it with imagemagick here
        // by converting it to the same format but with a fixed marker
        if ($image === null) {
            if (!$this->convertWithImIfPossible($tmpFilePathNoExt)) {
                $this->cleanupTempoarayFile($tmpFilePath, ['jpg', $imExtension]);
                return null;
            }
            //Try again after imagemagick conversion
            $image = $this->createImageFromPath($tmpFilePathNoExt . '.' . $imExtension, $maxX, $maxY);
        }
        $this->cleanupTempoarayFile($tmpFilePathNoExt, ['jpg', $imExtension]);
        return $image;
    }

    private function convertWithImIfPossible(string $filepath): bool
    {
        $imCapability = $this->systemInformationService->getAvailableImagemagickCapability();
        if ($imCapability === null) {
            return false;
        }
        return $this->imConverter->convertWithImagemagick($imCapability, $filepath);
    }

    private function createImageFromPath(string $tmpFilePath, int $maxX, int $maxY): ?Image
    {
        $image = new Image();
        $image->loadFromFile($tmpFilePath);
        if (!$image->valid()) {
            return null;
        }

        $image->scaleDownToFit($maxX, $maxY);
        return $image;
    }

    private function cleanupTempoarayFile(string $filePath, array $extensions): void
    {
        foreach ($extensions as $extension) {
            if (file_exists($filePath . '.' . $extension)) {
                unlink($filePath . '.' . $extension);
            }
        }

    }
}
