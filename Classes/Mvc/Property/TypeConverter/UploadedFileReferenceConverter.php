<?php

namespace WapplerSystems\FormExtended\Mvc\Property\TypeConverter;


use TYPO3\CMS\Core\Log\LogManager;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Domain\Model\AbstractFileFolder;
use TYPO3\CMS\Extbase\Error\Error;
use TYPO3\CMS\Extbase\Property\PropertyMappingConfigurationInterface;
use TYPO3\CMS\Form\Mvc\Property\Exception\TypeConverterException;
use TYPO3\CMS\Form\Service\TranslationService;
use TYPO3\CMS\Form\Slot\ResourcePublicationSlot;

class UploadedFileReferenceConverter extends \TYPO3\CMS\Form\Mvc\Property\TypeConverter\UploadedFileReferenceConverter {


    /**
     * Actually convert from $source to $targetType, taking into account the fully
     * built $convertedChildProperties and $configuration.
     *
     * @param array $source
     * @param string $targetType
     * @param array $convertedChildProperties
     * @param PropertyMappingConfigurationInterface $configuration
     * @return AbstractFileFolder|AbstractFileFolder[]|Error|null
     * @internal
     */
    public function convertFrom($source, $targetType, array $convertedChildProperties = [], PropertyMappingConfigurationInterface $configuration = null)
    {
        if ($source === '') {
            return null;
        }
        if (is_array($source) && !isset($source['tmp_name'])) {
            $resources = [];
            foreach ($source as $singleSource) {
                if (isset($singleSource['tmp_name']) && $singleSource['tmp_name'] === '') {
                    continue;
                }
                if (isset($singleSource['resourcePointer'])) {
                    $resources = array_merge($resources, $this->convertFromPointerToResource($singleSource, $targetType, $convertedChildProperties, $configuration));
                } else {
                    $resources[] = $this->convertFromSourceToResource($singleSource, $targetType, $convertedChildProperties, $configuration);
                }
            }
            return $resources;
        }
        return $this->convertFromSourceToResource($source, $targetType, $convertedChildProperties, $configuration);
    }

    protected function convertFromPointerToResource($source, $targetType, array $convertedChildProperties = [], PropertyMappingConfigurationInterface $configuration = null) {
        // slot/listener using `FileDumpController` instead of direct public URL in (later) rendering process
        $resourcePublicationSlot = GeneralUtility::makeInstance(ResourcePublicationSlot::class);

        if (!isset($source['error']) || $source['error'] === \UPLOAD_ERR_NO_FILE) {

            if (is_array($source['resourcePointer'] ?? null)) {
                $resources = [];
                foreach ($source['resourcePointer'] as $resourcePointerSource) {
                    try {
                        // File references use numeric resource pointers, direct
                        // file relations are using "file:" prefix (e.g. "file:5")
                        $resourcePointer = $this->hashService->validateAndStripHmac($resourcePointerSource);
                        if (strpos($resourcePointer, 'file:') === 0) {
                            $fileUid = (int)substr($resourcePointer, 5);
                            $resource = $this->createFileReferenceFromFalFileObject($this->resourceFactory->getFileObject($fileUid));
                        } else {
                            $resource = $this->createFileReferenceFromFalFileReferenceObject(
                                $this->resourceFactory->getFileReferenceObject($resourcePointer),
                                (int)$resourcePointer
                            );
                        }
                        $resourcePublicationSlot->add($resource->getOriginalResource()->getOriginalFile());
                        $resources[] = $resource;
                    } catch (\InvalidArgumentException $e) {
                        // Nothing to do. No file is uploaded and resource pointer is invalid. Discard!
                    }
                }
                return $resources;
            }
        }
        return [];
    }

    protected function convertFromSourceToResource($source, $targetType, array $convertedChildProperties = [], PropertyMappingConfigurationInterface $configuration = null) {
        // slot/listener using `FileDumpController` instead of direct public URL in (later) rendering process
        $resourcePublicationSlot = GeneralUtility::makeInstance(ResourcePublicationSlot::class);


        if ($source['error'] !== \UPLOAD_ERR_OK) {
            return GeneralUtility::makeInstance(Error::class, $this->getUploadErrorMessage($source['error']), 1471715915);
        }

        if (isset($this->convertedResources[$source['tmp_name']])) {
            return $this->convertedResources[$source['tmp_name']];
        }

        if ($configuration === null) {
            throw new \InvalidArgumentException('Argument $configuration must not be null', 1589183114);
        }

        try {
            $resource = $this->importUploadedResource($source, $configuration);
            $resourcePublicationSlot->add($resource->getOriginalResource()->getOriginalFile());
        } catch (TypeConverterException $e) {
            return $e->getError();
        } catch (\Exception $e) {
            // Do not pass the exception message to the visitor, it may contain paths or other internals
            // (same handling as TYPO3-CORE-SA-2026-029 in the core converter)
            GeneralUtility::makeInstance(LogManager::class)->getLogger(static::class)->error(
                'An unknown error has occurred when converting an uploaded file to a resource',
                ['exception' => $e]
            );
            return GeneralUtility::makeInstance(
                Error::class,
                GeneralUtility::makeInstance(TranslationService::class)->translate(
                    'upload.error.150530348',
                    null,
                    'EXT:form/Resources/Private/Language/locallang.xlf'
                ),
                1793200460
            );
        }

        $this->convertedResources[$source['tmp_name']] = $resource;
        return $resource;

    }


}
