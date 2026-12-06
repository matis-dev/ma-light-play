<?php

declare(strict_types=1);

namespace MaLighting\MaLightingTheme\Form;

use TYPO3\CMS\Core\Resource\Exception\FolderDoesNotExistException;
use TYPO3\CMS\Core\Resource\Exception\InsufficientFolderAccessPermissionsException;
use TYPO3\CMS\Core\Resource\ResourceFactory;
use TYPO3\CMS\Core\Resource\ResourceStorage;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Utility\PathUtility;
use TYPO3\CMS\Form\Domain\Model\FormElements\FileUpload;
use TYPO3\CMS\Form\Domain\Model\Renderable\RenderableInterface;
use TYPO3\CMS\Form\Domain\Runtime\FormRuntime;

/**
 * Core silently stores uploads in the public 1:/user_upload/ when saveToFileMount cannot be resolved.
 * This hook runs before the upload is moved and refuses the submission instead, so customer files never
 * become web-reachable. The visitor sees config.contentObjectExceptionHandler.errorMessage.
 */
final class RequirePrivateUploadFolder
{
    public function afterSubmit(FormRuntime $formRuntime, RenderableInterface $renderable, mixed $elementValue, array $requestArguments = []): mixed
    {
        if ($renderable instanceof FileUpload && !$this->isPrivateFolder((string)($renderable->getProperties()['saveToFileMount'] ?? ''))) {
            throw new \RuntimeException(
                sprintf('Form "%s": upload folder for "%s" is missing or public; submission refused.', $formRuntime->getIdentifier(), $renderable->getIdentifier()),
                1796515200
            );
        }
        return $elementValue;
    }

    private function isPrivateFolder(string $combinedIdentifier): bool
    {
        if ($combinedIdentifier === '' || PathUtility::isExtensionPath($combinedIdentifier)) {
            return false;
        }
        try {
            $storage = GeneralUtility::makeInstance(ResourceFactory::class)
                ->getFolderObjectFromCombinedIdentifier($combinedIdentifier)
                ->getStorage();
        } catch (\InvalidArgumentException|FolderDoesNotExistException|InsufficientFolderAccessPermissionsException) {
            return false;
        }
        return $storage instanceof ResourceStorage && !$storage->isPublic();
    }
}
