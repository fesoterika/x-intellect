const INSERTION = /\uFFFC|\[\[audio:\d+\]\]/g;
const textLength = (text) => [...text].length;

/** Изображения, файлы и шорткоды занимают отдельные блоки в документе Trix. */
export function separateInsertions({ document, selectedRange }) {
    const { Block, Document, Text, config } = window.Trix;
    const original = document.getBlocks();
    const output = [];
    const afterGroup = [];
    let position = 0;

    original.forEach((block, index) => {
        const text = block.getTextWithoutBlockBreak();
        const value = text.toString();
        const matches = [...value.matchAll(INSERTION)];

        if (!matches.length) {
            output.push({ block, spans: [[position, block.getLength()]] });
        } else {
            let remaining = new Text();
            let offset = 0;
            const spans = [];

            const keepText = (end) => {
                if (offset >= end) return;
                remaining = remaining.appendText(text.getTextAtRange([offset, end]));
                spans.push([position + offset, end - offset]);
            };

            matches.forEach(({ 0: insertion, index }) => {
                const start = textLength(value.slice(0, index));
                const length = textLength(insertion);
                keepText(start);
                offset = start + length;

                let media = Text.textForStringWithAttributes(insertion);
                if (insertion === '\uFFFC') {
                    const piece = text.getPieceAtPosition(start);
                    const attributes = piece.getAttributes();
                    const inherited = Object.keys(attributes).filter((name) => name in config.textAttributes);
                    inherited.forEach((name) => delete attributes[name]);
                    media = new Text([inherited.length ? piece.copyWithAttributes(attributes) : piece]);
                }

                afterGroup.push({ block: new Block(media), spans: [[position + start, length]] });
            });

            keepText(text.getLength());
            if (remaining.toString().trim()) {
                spans.push([position + text.getLength(), 1]);
                output.push({ block: block.copyWithText(remaining), spans });
            } else {
                afterGroup[afterGroup.length - 1].spans.push([position + text.getLength(), 1]);
            }
        }

        const next = original[index + 1];
        if (!next || !block.canBeGrouped(0) || !block.canBeGroupedWith(next, 0)) {
            output.push(...afterGroup.splice(0));
        }
        position += block.getLength();
    });

    const normalized = new Document(output.map(({ block }) => block));
    if (normalized.isEqualTo(document)) return;

    // Привязываем выделение к тем же символам после перестановки блоков.
    let destination = 0;
    const positions = new Map();
    output.forEach(({ block, spans }) => {
        let start = destination;
        spans.forEach(([source, length]) => {
            selectedRange.forEach((point) => {
                if (source < point && point <= source + length) {
                    positions.set(point, start + point - source);
                }
            });
            start += length;
        });
        destination += block.getLength();
    });

    return {
        document: normalized,
        selectedRange: selectedRange.map((point) => positions.get(point) ?? Math.min(point, normalized.getLength() - 1)).sort((a, b) => a - b),
    };
}

export function insertionEditor(editorEl) {
    editorEl.focus();
    const editor = editorEl.editor;
    const doc = editor.getDocument();
    const [position = doc.getLength() - 1] = editor.getSelectedRange() || [];
    const location = doc.locationFromPosition(position);
    const block = doc.getBlockAtIndex(location.index);
    const end = position - location.offset + block.getBlockBreakPosition();

    editor.setSelectedRange([end, end]);
    editor.recordUndoEntry('Вставить блок');
    return editor;
}

export function replaceAudioAttachment(editorEl, attachment, id) {
    const editor = editorEl.editor;
    const doc = editor.getDocument();
    const range = doc.getRangeOfAttachment(attachment);
    if (!range) return; // вложение удалили, пока шла загрузка

    const shortcode = `[[audio:${id}]]`;
    const text = window.Trix.Text.textForStringWithAttributes(shortcode);
    const selection = editor.getSelectedRange();
    editor.composition.withTargetLocationRange(doc.locationRangeFromRange(range), () => {
        editor.composition.insertText(text, { updatePosition: false });
    });

    if (editorEl.contains(document.activeElement)) {
        const [start, end] = range;
        editor.setSelectedRange(selection.map((point) => point < end ? point : point + shortcode.length - (end - start)));
    }
}

export function finishFileAttachment(editorEl, attachment, url) {
    // После разделения блока Trix может использовать закешированную фигуру
    // в состоянии загрузки, особенно если несколько файлов готовы подряд.
    const view = editorEl.editor.composition.delegate.compositionController;
    view.disableViewCaching();
    try {
        attachment.setUploadProgress(100);
        attachment.setAttributes({ url, href: url });
    } finally {
        view.enableViewCaching();
    }
}
