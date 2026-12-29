<?php

declare(strict_types=1);

namespace Imagera\AiMarks;

use DOMDocument;
use DOMXPath;

/**
 * What a picture says about itself: made with AI, or changed with it.
 *
 * A mark is a statement of whoever wrote the file. The signature of Content Credentials is not
 * checked, and a picture without a mark can still be made with AI.
 */
final class AiMark
{
    public const GENERATED = 'generated';
    public const ALTERED = 'altered';

    private const NAMESPACES = [
        'rdf' => 'http://www.w3.org/1999/02/22-rdf-syntax-ns#',
        'iptc' => 'http://iptc.org/std/Iptc4xmpExt/2008-02-29/',
        'aigc' => 'http://www.tc260.org.cn/ns/AIGC/1.0/',
    ];

    /**
     * @param string $status `generated` or `altered`
     * @param string $source Where the mark stands, for people to read
     */
    private function __construct(public readonly string $status, public readonly string $source)
    {
    }

    /** The mark of a picture file, or null when it carries none that can be read. */
    public static function read(string $path): ?self
    {
        $notes = PictureNotes::of($path);
        if (!$notes) {
            return null;
        }
        $texts = $notes->texts;
        $comment = $texts['comment'] ?? '';

        return self::found('Content Credentials', self::fromSourceTypes(
            array_filter(self::textsAfter($notes->c2pa, 'digitalSourceType'), fn ($link) => str_contains($link, '/digitalsourcetype/'))
        ))
            ?? self::found('IPTC photo metadata', self::fromSourceTypes(self::property($notes->xmp, 'iptc:DigitalSourceType')))
            ?? self::found('Stable Diffusion settings', self::fromSettings($texts['parameters'] ?? '') ?? self::fromSettings($comment))
            ?? self::found('ComfyUI workflow', self::fromWorkflow($texts['prompt'] ?? ''))
            ?? self::found('AIGC label', self::fromAigcLabel(
                [...self::property($notes->xmp, 'aigc:AIGC'), $texts['AIGC'] ?? '', str_contains($comment, 'AIGC') ? $comment : '']
            ));
    }

    private static function found(string $source, ?string $status): ?self
    {
        return $status === null ? null : new self($status, $source);
    }

    /**
     * The words of https://cv.iptc.org/newscodes/digitalsourcetype/, as links or on their own.
     * Content Credentials hold one for each step they record.
     *
     * @param iterable<string> $sourceTypes
     */
    private static function fromSourceTypes(iterable $sourceTypes): ?string
    {
        $generated = $mixed = $other = false;
        foreach ($sourceTypes as $sourceType) {
            switch (basename($sourceType)) {
                case 'trainedAlgorithmicMedia':
                case 'trainedAlgorithmicData':
                    $generated = true;
                    break;
                case 'compositeWithTrainedAlgorithmicMedia':
                case 'compositeSynthetic':
                    $mixed = true;
                    break;
                    // These say what was done to a picture, not where it comes from.
                case 'algorithmicallyEnhanced':
                case 'humanEdits':
                case 'minorHumanEdits':
                case 'empty':
                    break;
                default:
                    $other = true;
            }
        }

        return $mixed || ($generated && $other) ? self::ALTERED : ($generated ? self::GENERATED : null);
    }

    /** The settings line that Stable Diffusion programs write. */
    private static function fromSettings(string $settings): ?string
    {
        if (!str_contains($settings, 'Steps: ') || !str_contains($settings, 'Sampler: ')) {
            return null;
        }

        // Set when there was a picture to start from, and for the second pass over a large one.
        return str_contains($settings, 'Denoising strength: ') && !str_contains($settings, 'Hires ') ? self::ALTERED : self::GENERATED;
    }

    /** ComfyUI keeps its steps: it made the picture itself only when one of them is a sampler. */
    private static function fromWorkflow(string $steps): ?string
    {
        $kinds = implode(' ', self::textsAfter($steps, '"class_type"'));
        if (!str_contains($kinds, 'Sampler')) {
            return null;
        }

        return str_contains($kinds, 'LoadImage') ? self::ALTERED : self::GENERATED;
    }

    /**
     * The label of the Chinese standard GB 45438-2025: 1 stands for "made with AI", 2 and 3 for guesses.
     *
     * @param list<string> $labels
     */
    private static function fromAigcLabel(array $labels): ?string
    {
        foreach ($labels as $label) {
            if ((self::textsAfter($label, '"Label"')[0] ?? null) === '1') {
                return self::GENERATED;
            }
        }

        return null;
    }

    /**
     * The values of an XMP property of the picture itself, not of the pictures it was made from.
     *
     * @param list<string> $packets
     * @return list<string>
     */
    private static function property(array $packets, string $name): array
    {
        $values = [];
        foreach ($packets as $packet) {
            $packet = trim($packet, " \t\r\n\0\u{FEFF}");
            $document = new DOMDocument();
            if (stripos($packet, '<!DOCTYPE') !== false || $packet === ''
                || !@$document->loadXML($packet, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
                continue;
            }
            $xpath = new DOMXPath($document);
            foreach (self::NAMESPACES as $prefix => $address) {
                $xpath->registerNamespace($prefix, $address);
            }
            $picture = '//rdf:RDF/rdf:Description';
            foreach ($xpath->query("$picture/@$name | $picture/$name//text() | $picture/$name/@rdf:resource") as $node) {
                $values[] = trim($node->nodeValue);
            }
        }

        return array_values(array_filter($values, 'strlen'));
    }

    /**
     * The text behind every `$key`, in CBOR or in JSON, the two forms these marks are written in.
     *
     * @return list<string>
     */
    private static function textsAfter(string $data, string $key): array
    {
        $texts = [];
        for ($at = 0; ($at = strpos($data, $key, $at)) !== false;) {
            $at += strlen($key);
            $head = ord($data[$at] ?? "\0");
            if ($head >= 0x60 && $head <= 0x77) {
                // CBOR writes the length of a text in front of it.
                $texts[] = substr($data, $at + 1, $head - 0x60);
            } elseif ($head === 0x78) {
                $texts[] = substr($data, $at + 2, ord($data[$at + 1] ?? "\0"));
            } elseif (preg_match('/\G"?\s*:\s*"([^"]*)"/', $data, $found, 0, $at)) {
                $texts[] = $found[1];
            }
        }

        return $texts;
    }
}
