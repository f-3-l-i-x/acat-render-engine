# acat-render-engine

Renders `.docx` Word documents as templates: fields, repeating blocks and conditional logic can be
defined directly inside the document by an author in Word, and are then filled in and evaluated
against PHP data at render time.

## Requirements

- PHP >= 8.5
- Extensions: `dom`, `json`, `mbstring`, `xml`, `zip`, `libxml`

## Installation

```bash
composer require acat/render-engine
```

## How it works

A `.docx` file is a zip archive of XML parts (`word/document.xml`, `word/settings.xml`, headers,
footers, ...). The engine:

1. Opens the archive and reads its content parts (`ACAT\Document\Word\WordDocument`).
2. **Normalizes** each part: Word frequently splits a placeholder across several `<w:t>` runs
   whenever the text has mixed formatting (e.g. `${F:101}` typed with a different font on the
   digits). The `Normalizer` finds these runs and merges them back into a single text node before
   parsing continues (`ACAT\Parser\Normalizer\Normalizer`).
3. **Generates tags**: every `${...}` marker found in the merged text is turned into a small custom
   XML element (`acat:field`, `acat:text`, `acat:view`, `acat:block`, `acat:condition`) inserted
   right into the Word XML, next to the surrounding `w:t`/`w:r`/`w:p` nodes
   (`ACAT\Parser\Tag\TagGenerator`).
4. **Collects elements**: `ACAT\Parser\Element\ElementGenerator` walks the tagged document and
   groups everything into fields, text, views, conditions and blocks (with their child elements).
5. **Renders**: `ACAT\Render\RenderEngine` replaces each field/text/view element with the
   corresponding value, evaluates conditions and repeats blocks, then `WordDocument::save()` writes
   the modified parts back into the `.docx` archive.

## Placeholder syntax

Markers are written directly into the Word document text as `${...}`.

| Marker | Meaning |
|---|---|
| `${F:id}` | **Field.** Replaced with the plain-text value for `id`. |
| `${T:text}` | **Static text.** Replaced with `text` itself; mainly useful together with a condition, e.g. to print a fixed label only when a condition is met. |
| `${V:name}` | **View.** A named value that is not stored in a field but computed by the calling application for the record being printed, e.g. `${V:V_SALUTATION}` → `Sehr geehrte Frau`. The engine only inserts the value it is given (see below). |
| `${B:Start}` / `${B:End}` | **Block start / block end.** Marks the boundaries of a repeating region (see below). |
| `${C:id:expression:action}` | **Condition.** Evaluates `expression` against the value of field or view `id` and, if true, performs `action` (see below). |

### Fields and text

```
Customer number: ${F:101}
```

If the rendered data provides a value for field `101`, the marker is replaced with it; if no value
is provided, the marker is simply removed (a missing value renders as nothing, not as an error).

### Views

```
${V:V_SALUTATION} ${F:102},
```

A view stands for a value that has to be derived from the record when the document is printed —
a salutation built from the contact's gender, the start date of a cohort, the current semester, a
running number for each row of a block. The template only names the view; the engine does not know
how to compute it:

1. The application asks `RecordStructure` (see below) which views a template uses.
2. It computes a value for every view name and passes it under `views` — at the top level of the
   content part, or per row inside a block.
3. The engine replaces each `${V:name}` with that value, exactly like a field.

In aCat, each view name is handled by a view processor in `ACAT\Modul\Core\Processor` (or a
module-specific one): `V_SALUTATION` by `CoreViewProcessorSalutation`, `V_WB_VON` by
`CoreViewProcessorWbVon`, `V_NUMBER` by `CoreViewProcessorNumber`, and so on.

- View names start with `V_` by convention. `RecordStructure` relies on that prefix to report a
  condition on a view (e.g. `${C:V_MABO_APPLICATIONS:<>:1}`) as a view the template needs.
- Outside of blocks, conditions can test view values the same way as field values. Inside a
  block, a condition only sees the field values of its row, not the row's views.
- A view value may contain the literal substring `<w:br/>`; each occurrence becomes a line break,
  so a view can produce several lines (e.g. one entry per line). A `<w:br/>` that is not followed
  by text — at the end of the value or directly before another `<w:br/>` — is rendered twice, so
  a value ending with `<w:br/>` is followed by an empty line. Existing templates rely on this.
- A view without a value is removed, like a field.

### Conditions

```
${C:101:<>:0}
```

Supported operators: `=`, `<>`, `<`, `>`, `>=`, `<=`. The right-hand side can be a literal
(`${C:101:=:1000}`) or another field's value, referenced as `FIELD_COMPARE_<id>`. Values that look
like a `d.m.Y` date are normalized before comparing so `01.02.2024` and `2024-02-01` compare
correctly.

The `action` selects what gets removed when the condition is true:

| Action | Effect |
|---|---|
| `0` | Delete the whole paragraph the condition is in. |
| `1` | Delete every remaining field/text/view inside the condition's element. |
| `2` | Delete the next field/text/view marker that follows. |
| `3` | Delete everything remaining after the condition in its parent run. |
| `4` | Delete everything up to (and including) the next field/text/view/condition marker. |

A condition marker is always removed after evaluation, whether or not it triggered — it never
appears in the rendered output.

### Blocks

A block repeats everything between `${B:Start}` and `${B:End}` once per row of data. Blocks may wrap a
single word (`w:t`), a paragraph (`w:p`), a table row (`w:tr`) or a table cell (`w:tc`) — the engine
detects which one applies from the position of the start/end markers. Start and end markers of one
block must be siblings (or in sibling paragraphs/rows/cells); blocks cannot be nested.

```
${B:Start}${F:101} – ${F:102}${B:End}
```

placed inside a table row and fed three rows of data repeats that row three times, once per entry.

`Start`/`End` are case-insensitive. The older markers `${B:0}` (start) and `${B:1}` (end) are still
accepted, so existing templates keep working; new templates should use `${B:Start}`/`${B:End}`.

## Rendering a document

```php
use ACAT\Document\Word\WordDocument;
use ACAT\Render\RenderEngine;

$document = new WordDocument('/path/to/template.docx');

$values = [
    'word/document.xml' => [
        'fields' => [
            '101' => 'Ada Lovelace',
        ],
        'views' => [
            'V_SALUTATION' => 'Sehr geehrte Frau',
        ],
        'blocks' => [
            // block 0 = the first ${B:Start}...${B:End} pair found in the document
            0 => [
                'fields' => [
                    0 => ['101' => 'Row one'],
                    1 => ['101' => 'Row two'],
                ],
                // one value-set per row, same order as 'fields'
                'views' => [
                    0 => ['V_NUMBER' => 1],
                    1 => ['V_NUMBER' => 2],
                ],
            ],
        ],
    ],
];

$engine = new RenderEngine($logger); // $logger is optional, any PSR-3 LoggerInterface
$engine->render($document, $values);
```

Values are keyed by the content part they belong to (`word/document.xml`, or a header/footer part),
then by `fields`, `views` and `blocks`. Blocks are addressed by their numeric position in the
document (`0` for the first block found, `1` for the second, and so on), and each block's `fields`/
`views` is itself a list of one value-set per repeated row.

## Inspecting a template

`ACAT\Render\RecordStructure` parses a template without rendering it and reports which field,
view, condition and block IDs it references — useful for validating a template or building a form
for the data it expects:

```php
use ACAT\Document\Word\WordDocument;
use ACAT\Render\RecordStructure;

$structure = new RecordStructure(new WordDocument('/path/to/template.docx'));
$recordStructure = $structure->getRecordStructure();
// ['word/document.xml' => ['views' => [...], 'fields' => [...], 'blocks' => [...], 'conditions' => [...]]]
```

`validate()` checks the same document for `${B:Start}`/`${B:End}` markers that could not be paired into a
block — e.g. one of them was accidentally deleted or duplicated while editing the template. An
unpaired marker is never rendered or cleaned up; it silently stays in the output as a raw XML
element, so this is meant to be checked before rendering:

```php
$problems = $structure->validate();
// [] if the template is fine, otherwise e.g. ['word/document.xml' => ['1 block marker(s) could not be paired into a start/end block']]
```

## Password-protecting a document

`WordDocument::protect(?string $password = null)` marks the document read-only using Word's own
document-protection mechanism (a random password is generated if none is given).

**This is not encryption and not access control.** It is the same "Restrict Editing" feature Word
itself offers — a UI-level restriction that Word enforces while editing, not a way to keep the
document's contents confidential. Anyone with the file can read it normally, and the restriction is
trivially removed by deleting the `w:documentProtection` element from `word/settings.xml` or by
using any of the widely available password-removal tools. Use it to discourage accidental edits,
not to protect sensitive content.

## Testing

```bash
composer install
vendor/bin/phpunit
```

## License

MIT, see [LICENSE](LICENSE) — free to use, modify and distribute, provided the copyright notice
(Ronny Krämer, Akademie für Weiterbildung, Universität Bremen) stays in every copy.
