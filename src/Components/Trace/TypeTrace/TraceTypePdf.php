<?php

/*
 * Copyright (c) 2023. | Cyndel Herolt | IUT de Troyes  - All Rights Reserved
 * @author cyndelherolt
 * @project UniFolio
 */
namespace App\Components\Trace\TypeTrace;

use App\Components\Trace\Form\TraceTypePdfType;
use App\Repository\TraceRepository;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\HttpFoundation\File\Exception\FileException;

class TraceTypePdf extends AbstractTrace implements TraceInterface
{
    final public const TAG_TYPE_TRACE = 'pdf';
    final public const FORM = TraceTypePdfType::class;
    final public const HELP = 'Upload de pdf : Taille maximale XMo';
    final public const ICON = 'fa-solid fa-3x fa-file-pdf';
    final public const TEMPLATE = 'Components/Trace/type/pdf.html.twig';
    final public const ID = '3';
    private $params;


    public function __construct(protected TraceRepository $traceRepository, ParameterBagInterface $params)
    {
        $this->type_trace = 'TraceTypePdf';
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
        // 8Mo en octets
        $max_size = 8 * 1024 * 1024;
        $pdfFiles = $form['contenu']->getData();

        $contenu = [];
        if ($existingContenu != null) {
            foreach ($existingContenu as $content) {
                $contenu[] = $content;
            }
        }

        if ($pdfFiles) {
            $filesDirectory = (string) $this->params->get('files_directory');
            foreach ($pdfFiles as $pdfFile) {
                // Vérifier si la taille du PDF est inférieure ou égale à 8 Mo
                if ($pdfFile->getSize() > $max_size) {
                    $error = 'Le fichier doit faire 8mo maximum';
                    return array('success' => false, 'error' => $error);
                }
                if ('pdf' === $pdfFile->guessExtension()) {
                    $pdfFileName = bin2hex(random_bytes(16)) . '.pdf';
                    try {
                        $pdfFile->move($filesDirectory, $pdfFileName);
                    } catch (FileException) {
                        return array('success' => false, 'error' => 'Impossible d\'enregistrer le fichier PDF');
                    }
                    $contenu[] = '/upload/files/' . $pdfFileName;
                } else {
                    $error = 'Le fichier n\'est pas au bon format';
                    return array('success' => false, 'error' => $error);
                }
            }
        }

        if (empty($contenu)) {
            $error = 'Veuillez ajouter au moins un fichier';
            return array('success' => false, 'error' => $error);
        }

        $trace->setContenu($contenu);
        $traceRepository->save($trace, true);
        return array('success' => true);
    }
}
