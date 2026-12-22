<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Jiannei\Response\Laravel\Support\Facades\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

enum ReadmeCode: int
{
    case MODEL_NOT_FOUND = -1;
}

function readmeExamples(string $file, string $language): array
{
    $markdown = file_get_contents(dirname(__DIR__, 2).'/'.$file);
    preg_match_all('/^```'.$language.'\R(.*?)^```\s*$/ms', $markdown, $blocks);

    return $blocks[1];
}

test('both READMEs link to existing sections and show the same inline code and PHP examples', function () {
    $inline = [];
    $examples = [];

    foreach (['README.md', 'README-EN.md'] as $file) {
        $markdown = file_get_contents(dirname(__DIR__, 2).'/'.$file);
        preg_match_all('/^#+ (.+)$/m', $markdown, $headings);
        $anchors = array_map(
            fn ($title) => str_replace(' ', '-', preg_replace('/[^\pL\pN _-]/u', '', mb_strtolower(trim($title)))),
            $headings[1],
        );
        preg_match_all('/\]\(#([^)]+)\)/', $markdown, $links);
        $this->assertSame([], array_values(array_diff($links[1], $anchors)), $file);

        preg_match_all('/`([^`\r\n]+)`/', $markdown, $references);
        $inline[$file] = $references[1];

        foreach (readmeExamples($file, 'php') as $php) {
            // Check syntax and compare the code without executing documentation.
            $tokens = PhpToken::tokenize(str_starts_with($php, '<?php') ? $php : "<?php\n".$php, TOKEN_PARSE);
            $examples[$file][] = array_values(array_map(
                fn ($token) => $token->text,
                array_filter($tokens, fn ($token) => ! $token->isIgnorable()),
            ));
        }
    }

    expect($inline['README.md'])->toBe($inline['README-EN.md'])
        ->and($examples['README.md'])->not->toBeEmpty()->toBe($examples['README-EN.md']);
});

test('the JSON examples match real responses in both languages', function () {
    config(['app.debug' => false]);
    app()->setLocale('en');
    Route::get('/form', fn (): never => throw ValidationException::withMessages([
        'email' => ['Invalid email.', 'Too long.'],
    ]));
    $examples = [
        'success' => Response::success(['name' => 'Jiannei']),
        'failure' => Response::fail('User not found', ReadmeCode::MODEL_NOT_FOUND, httpStatus: 404),
        'validation' => $this->getJson('/form')->assertUnprocessable(),
    ];
    expect($examples['success']->getStatusCode())->toBe(HttpResponse::HTTP_OK)
        ->and($examples['failure']->getStatusCode())->toBe(HttpResponse::HTTP_NOT_FOUND);

    foreach (['README.md', 'README-EN.md'] as $file) {
        $blocks = readmeExamples($file, 'json');
        $this->assertCount(count($examples), $blocks, $file);
        foreach ($examples as $label => $response) {
            $expected = json_decode(array_shift($blocks), flags: JSON_THROW_ON_ERROR);
            // Preserve JSON types, especially empty objects versus empty lists.
            $this->assertSame(
                json_encode($expected, JSON_THROW_ON_ERROR),
                json_encode($response->getData(), JSON_THROW_ON_ERROR),
                "$file - $label",
            );
        }
    }
});
