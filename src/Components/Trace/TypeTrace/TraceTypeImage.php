<?php

/*
 * Copyright (c) 2023. | Cyndel Herolt | IUT de Troyes  - All Rights Reserved
 * @author cyndelherolt
 * @project UniFolio
 */
namespace App\Components\Trace\TypeTrace;

use App\Components\Trace\Form\TraceTypeImageType;
use App\Repository\TraceRepository;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\HttpFoundation\File\Exception\FileException;

class TraceTypeImage extends AbstractTrace implements TraceInterface
{
    final public const TAG_TYPE_TRACE = 'image';
    final public const FORM = TraceTypeImageType::class;
    final public const HELP = 'Upload d\'image - format accepté : jpg, jpeg, png, gif';
    final public const ICON = 'fa-solid fa-3x fa-image';
    final public const TEMPLATE = 'Components/Trace/type/image.html.twig';
    final public const ID = '1';
    private $params;

    public function __construct(protected TraceRepository $traceRepository, ParameterBagInterface $params)
    {
        $this->type_trace = 'TraceTypeImage';
        $this->params = $params;
    }

    public function display(): string
    {
        return self::TAG_TYPE_TRACE;
    }

    public function getId(): ?string
    {
        return self::ID;
    }

    public function getTypeTrace(): ?string
    {
        return $this->type_trace;
    }

    public function save($form, $trace, $traceRepository, $traceRegistry, $existingContenu): array
    {
        $max_size = 2 * 1024 * 1024; // 2 Mo en octets
        $imageFiles = $form['contenu']->getData();

            $contenu = [];
        if ($existingContenu != null) {
            foreach ($existingContenu as $content) {
                $contenu[] = $content;
            }
        }

        if ($imageFiles) {
            $filesDirectory = (string) $this->params->get('files_directory');
            foreach ($imageFiles as $imageFile) {
                // Vérifier si la taille de l'image est inférieure ou égale à 2 Mo
                if ($imageFile->getSize() > $max_size) {
                    $error = 'Le fichier doit faire 2mo maximum';
                    return array('success' => false, 'error' => $error);
                }
                $extension = $imageFile->guessExtension();
                // Vérifier si le fichier est au bon format
                if (null !== $extension && in_array($extension, ['jpg', 'jpeg', 'png', 'gif', 'svg', 'webp'], true)) {
                    $imageFileName = bin2hex(random_bytes(16)) . '.' . $extension;
                    try {
                        $imageFile->move($filesDirectory, $imageFileName);
                    } catch (FileException) {
                        return array('success' => false, 'error' => 'Impossible d\'enregistrer le fichier image');
                    }
                    $contenu[] = '/upload/files/' . $imageFileName;
                } else {
                    $error = 'Le fichier n\'est pas au bon format - formats acceptés : jpg, jpeg, png, gif, svg, webp';
                    return array('success' => false, 'error' => $error);
                }
            }
        }

        if (empty($contenu)) {
            $error = 'Veuillez ajouter un fichier';
            return array('success' => false, 'error' => $error);
        }

        $trace->setContenu($contenu);
        return array('success' => true);
    }
}
