<?php

namespace App\Services;

use DOMComment;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;
use DOMXPath;
use SplObjectStorage;

class ContentBlocks
{
    private const AUDIO = '/(\[\[audio:\d+\]\])/';

    private const MEDIA = 'figure|img|picture|table|iframe|audio|video|object|embed|hr';

    private const MEDIA_CLASS = '/(?:^|\s)xi-(?:embed|download|gallery|imgtable)(?:\s|$)/';

    private const TEXT_BLOCK = 'p|h[1-6]|blockquote|ol|ul|li|dl|dd|dt|pre|address';

    private const INLINE = 'a|b|strong|i|em|span|small|mark|s|strike|u|del|ins|sub|sup|code|kbd|samp|var|abbr|cite|q';

    public function normalize(?string $html): string
    {
        $html = (string) $html;
        if (! preg_match('~<(?:'.self::MEDIA.')\b|\[\[audio:|xi-(?:embed|download|gallery|imgtable)~i', $html)) {
            return $html;
        }

        $doc = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8"><body>'.$html.'</body>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $root = $doc->getElementsByTagName('body')->item(0);
        if (! $root || ! $this->moveInsertions($root)) {
            return $html;
        }

        $out = '';
        foreach ($root->childNodes as $child) {
            $out .= $doc->saveHTML($child);
        }

        return $out;
    }

    private function moveInsertions(DOMElement $root): bool
    {
        $doc = $root->ownerDocument;
        $xpath = new DOMXPath($doc);
        $anchors = new SplObjectStorage;
        $changed = false;

        foreach (iterator_to_array($xpath->query('.//* | .//text()[contains(., "[[audio:")]', $root)) as $node) {
            $audio = $node instanceof DOMText;
            if ($audio ? ! preg_match(self::AUDIO, $node->data) : ! $this->isMedia($node)) {
                continue;
            }

            $wrappers = [];
            for ($parent = $node->parentNode; $parent instanceof DOMElement && $this->isTextWrapper($parent); $parent = $parent->parentNode) {
                $wrappers[] = $parent;
            }

            // Сохраняем ссылку, если она целиком относится к картинке или фигуре.
            $link = $wrappers[0] ?? null;
            if (! $audio && $link?->tagName === 'a' && $link->childElementCount === 1
                && in_array($node->tagName, ['img', 'picture', 'figure'], true)
                && trim($link->textContent) === trim($node->textContent)) {
                $node = array_shift($wrappers);
            }

            if ($wrappers === [] || ($parent instanceof DOMElement && $this->isMedia($parent))) {
                continue;
            }

            $outer = end($wrappers);
            if (! $audio && count($wrappers) === 1 && $outer->tagName === 'div' && ! $outer->hasAttributes()) {
                $this->splitParagraph($outer, $node);
                $changed = true;
                continue;
            }

            $anchor = $anchors->contains($outer) ? $anchors[$outer] : $outer;
            if ($audio) {
                $parts = preg_split(self::AUDIO, $node->data, -1, PREG_SPLIT_DELIM_CAPTURE);
                $node->data = '';
                foreach ($parts as $index => $part) {
                    if ($index % 2 === 0) {
                        $node->data .= $part;
                    } else {
                        $anchor = $this->insertAfter($anchor, $doc->createTextNode($part));
                    }
                }
            } else {
                // TrixEmbeds использует замыкающий комментарий при повторном открытии формы.
                $marker = $node->nextSibling;
                $anchor = $this->insertAfter($anchor, $node);
                if ($marker instanceof DOMComment && $marker->data === '/xi-embed') {
                    $anchor = $this->insertAfter($anchor, $marker);
                }
            }

            $anchors[$outer] = $anchor;
            $changed = true;
            foreach ($wrappers as $wrapper) {
                if (! $this->hasContent($wrapper)) {
                    $wrapper->parentNode?->removeChild($wrapper);
                }
            }
        }

        return $changed;
    }

    /** Сохраняет порядок текста и иллюстраций в старых абзацах Trix. */
    private function splitParagraph(DOMElement $paragraph, DOMNode $media): void
    {
        $end = $media->nextSibling;
        $anchor = $this->insertAfter($paragraph, $media);
        if ($end instanceof DOMComment && $end->data === '/xi-embed') {
            $next = $end->nextSibling;
            $anchor = $this->insertAfter($anchor, $end);
            $end = $next;
        }

        if ($end !== null) {
            $tail = $paragraph->ownerDocument->createElement('div');
            while ($end !== null) {
                $next = $end->nextSibling;
                $tail->appendChild($end);
                $end = $next;
            }
            if ($this->hasContent($tail)) {
                $this->insertAfter($anchor, $tail);
            }
        }
        if (! $this->hasContent($paragraph)) {
            $paragraph->parentNode->removeChild($paragraph);
        }
    }

    private function isMedia(DOMNode $node): bool
    {
        return $node instanceof DOMElement
            && (preg_match('~^(?:'.self::MEDIA.')$~', $node->tagName) || preg_match(self::MEDIA_CLASS, $node->getAttribute('class')));
    }

    private function isTextWrapper(DOMElement $node): bool
    {
        if ($this->isMedia($node)) {
            return false;
        }
        if (preg_match('~^(?:'.self::TEXT_BLOCK.'|'.self::INLINE.')$~', $node->tagName)) {
            return true;
        }
        if ($node->tagName !== 'div' || $node->hasAttribute('class')) {
            return false;
        }

        foreach ($node->childNodes as $child) {
            if ($child instanceof DOMElement && ! $this->isMedia($child)
                && preg_match('~^(?:'.self::TEXT_BLOCK.'|div|section|article)$~', $child->tagName)) {
                return false;
            }
        }

        // Trix использует div и для абзацев, и для уже отдельных вставок.
        // Нейтральная обёртка блока с одним вложением корректна.
        return $this->hasProse($node);
    }

    private function hasProse(DOMNode $node): bool
    {
        foreach ($node->childNodes as $child) {
            if ($child instanceof DOMText && preg_match('/[^\s\x{00a0}]/u', preg_replace(self::AUDIO, '', $child->data))) {
                return true;
            }
            if ($child instanceof DOMElement && ! $this->isMedia($child) && $this->hasProse($child)) {
                return true;
            }
        }

        return false;
    }

    private function hasContent(DOMElement $node): bool
    {
        foreach ($node->childNodes as $child) {
            if ($child instanceof DOMComment || ($child instanceof DOMElement && $child->tagName !== 'br')
                || ($child instanceof DOMText && preg_match('/[^\s\x{00a0}]/u', $child->data))) {
                return true;
            }
        }

        return false;
    }

    private function insertAfter(DOMNode $anchor, DOMNode $node): DOMNode
    {
        return $anchor->parentNode->insertBefore($node, $anchor->nextSibling);
    }
}
