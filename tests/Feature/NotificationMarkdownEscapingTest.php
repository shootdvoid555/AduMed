<?php

use App\Models\Student;
use App\Models\StudentAppointment;
use App\Models\User;
use App\Notifications\AppointmentReminderNotification;
use App\Notifications\AppointmentStatusChangedNotification;
use App\Notifications\OutbreakAlertNotification;
use App\Notifications\PatientAccountCreatedNotification;
use App\Notifications\PatientPasswordResetCodeNotification;
use App\Notifications\RescheduleOfferExpiredNotification;
use Illuminate\Mail\Markdown;
use Illuminate\Notifications\Messages\MailMessage;

// Each payload must come out as the same visible text (whitespace collapsed)
// in both parts of the email: no markup of its own in the HTML part, and no
// escape characters in the plain-text part.
dataset('markdown payloads', [
    'link' => '[Click here](https://example.com)',
    'branded link' => '[Official AduMed notice](https://example.com/login)',
    'reference link' => "[x][1]\n\n[1]: https://example.com",
    'image' => '![logo](https://example.com/x.png)',
    'emphasis and code' => '**URGENT** _verify_ *now* `code`',
    'heading' => '# Official notice',
    'blockquote' => '> Quoted official notice',
    'horizontal rule' => "line\n\n---\n\nmore",
    'list start' => '- item',
    'ordered list start' => '1. first',
    'fenced code' => "```\ncode\n```",
    'raw html' => '<a href="https://example.com">x</a><script>alert(1)</script>',
    'encoded html' => '&lt;b&gt;bold&lt;/b&gt; &#106;avascript',
    'javascript url' => '[js](javascript:alert(1))',
    'data url' => '[d](data:text/html,<script>alert(1)</script>)',
    'trailing backslash' => 'name\\',
]);

function markdownTestStudent(string $firstName): Student
{
    return (new Student)->forceFill([
        'student_number' => 202699001,
        'first_name' => $firstName,
        'last_name' => 'Test',
        'email' => 'markdown@example.com',
    ]);
}

function markdownTestAppointment(array $attributes = []): StudentAppointment
{
    $appointment = (new StudentAppointment)->forceFill([
        'student_number' => 202699001,
        'scheduled_at' => now()->addDays(2)->setTime(9, 0),
        'appointment_type' => 'General',
        'clinic_branch' => 'ST Clinic',
        ...$attributes,
    ]);
    $appointment->id = 1;

    return $appointment;
}

function renderedMail(MailMessage $message): string
{
    return preg_replace('/ style="[^"]*"/', '', (string) $message->render());
}

/** The plain-text alternative, built the same way MailChannel builds it. */
function renderedText(MailMessage $message): string
{
    return (string) app(Markdown::class)->renderText($message->markdown, $message->data());
}

/** The text part must carry $expectedLine verbatim, as one line. */
function expectTextLine(string $text, string $expectedLine): void
{
    expect(array_map(trim(...), explode("\n", $text)))->toContain($expectedLine);
}

/** Inner HTML of the first match of $pattern's capture group. */
function mailFragment(string $html, string $pattern): string
{
    expect(preg_match($pattern, $html, $m))->toBe(1, "Pattern {$pattern} not found in mail");

    return trim($m[1]);
}

function expectLiteral(string $fragment, string $expectedText): void
{
    expect($fragment)->not->toMatch('/<(a|img|strong|em|code|pre|h\d|hr|blockquote|ul|ol|li|script)\b/i')
        ->and(html_entity_decode($fragment, ENT_QUOTES | ENT_HTML5))->toBe($expectedText);
}

function collapsed(string $value): string
{
    return trim(preg_replace('/\s+/u', ' ', $value));
}

const GREETING = '#<h1>(.*?)</h1>#s';

it('renders a markdown first name and staff remark literally in the status email', function (string $payload) {
    $message = (new AppointmentStatusChangedNotification(markdownTestAppointment(), 'rejected', $payload))
        ->toMail(markdownTestStudent($payload));
    $mail = renderedMail($message);

    expectLiteral(mailFragment($mail, GREETING), 'Hello '.collapsed($payload).',');
    expectLiteral(mailFragment($mail, '#<p><strong>Note from the clinic:</strong>(.*?)</p>#s'), collapsed($payload));

    $text = renderedText($message);
    expectTextLine($text, '# Hello '.collapsed($payload).',');
    expectTextLine($text, '**Note from the clinic:** '.collapsed($payload));
})->with('markdown payloads');

it('renders a markdown first name and reason literally in the reminder email', function (string $payload) {
    $message = (new AppointmentReminderNotification(markdownTestAppointment(['reason' => $payload])))
        ->toMail(markdownTestStudent($payload));
    $mail = renderedMail($message);

    expectLiteral(mailFragment($mail, GREETING), 'Hello '.collapsed($payload).',');
    expectLiteral(mailFragment($mail, '#<p><strong>Reason:</strong>(.*?)</p>#s'), collapsed($payload));

    $text = renderedText($message);
    expectTextLine($text, '# Hello '.collapsed($payload).',');
    expectTextLine($text, '**Reason:** '.collapsed($payload));
})->with('markdown payloads');

it('renders a markdown first name literally in the account activation email', function (string $payload) {
    $student = markdownTestStudent($payload);
    $message = (new PatientAccountCreatedNotification($student))->toMail($student);

    expectLiteral(mailFragment(renderedMail($message), GREETING), 'Hello Klasmeyt '.collapsed($payload).',');
    expectTextLine(renderedText($message), '# Hello Klasmeyt '.collapsed($payload).',');
})->with('markdown payloads');

it('renders a markdown first name literally in the expired offer email', function (string $payload) {
    $message = (new RescheduleOfferExpiredNotification(markdownTestAppointment(), now()->addDays(3)))
        ->toMail(markdownTestStudent($payload));

    expectLiteral(mailFragment(renderedMail($message), GREETING), 'Hello Klasmeyt '.collapsed($payload).',');
    expectTextLine(renderedText($message), '# Hello Klasmeyt '.collapsed($payload).',');
})->with('markdown payloads');

it('renders a markdown first name literally in the password reset email', function (string $payload) {
    $message = (new PatientPasswordResetCodeNotification('AB12CD'))->toMail(markdownTestStudent($payload));

    expectLiteral(mailFragment(renderedMail($message), GREETING), 'Hello Klasmeyt '.collapsed($payload).',');
    expectTextLine(renderedText($message), '# Hello Klasmeyt '.collapsed($payload).',');
})->with('markdown payloads');

it('shows names exactly as typed in the password reset email', function (string $name) {
    $message = (new PatientPasswordResetCodeNotification('AB12CD'))->toMail(markdownTestStudent($name));

    expectLiteral(mailFragment(renderedMail($message), GREETING), "Hello Klasmeyt {$name},");

    $text = renderedText($message);
    expectTextLine($text, "# Hello Klasmeyt {$name},");
    // No escape left behind, unless the name itself was typed with one.
    expect(substr_count($text, '&#'))->toBe(substr_count($name, '&#'));
})->with([
    'Maria',
    'John_Doe',
    "O'Brien",
    'José Dela Cruz Jr.',
    '[Click here](https://evil.example)',
    '**Official** _notice_ ~old~',
    '<b>Bold</b> & <img src=x>',
    '&amp; &#60;tag&#62;',
]);

it('keeps the bold reset code and the greeting fallbacks in the password reset email', function () {
    $message = (new PatientPasswordResetCodeNotification('AB12CD'))->toMail(markdownTestStudent('Maria'));

    expect(renderedMail($message))->toContain('<p><strong>AB12CD</strong></p>')
        ->not->toContain('<a href="https://evil');
    expectTextLine(renderedText($message), '**AB12CD**');

    $byName = new User(['name' => 'Fallback_Name']);
    expectLiteral(
        mailFragment(renderedMail((new PatientPasswordResetCodeNotification('AB12CD'))->toMail($byName)), GREETING),
        'Hello Klasmeyt Fallback_Name,',
    );
    expectLiteral(
        mailFragment(renderedMail((new PatientPasswordResetCodeNotification('AB12CD'))->toMail(new User)), GREETING),
        'Hello Klasmeyt there,',
    );
});

it('renders markdown college and department names literally in the outbreak alert', function (string $payload) {
    $message = (new OutbreakAlertNotification(
        ['active_outbreaks' => 1, 'total_cases_7d' => 3],
        [['college' => $payload, 'department' => $payload, 'attack_rate' => 5, 'new_cases' => 3, 'population_at_risk' => 60]],
    ))->toMail(new User);

    $expected = collapsed($payload).' / '.collapsed($payload).' — 5% attack rate (3 case(s) in a population of 60)';
    expectLiteral(mailFragment(renderedMail($message), '#<li>(.*?)</li>#s'), $expected);
    expectTextLine(renderedText($message), '- '.$expected);
})->with('markdown payloads');

it('shows names exactly as typed in both parts of the email', function (string $name) {
    $message = (new AppointmentStatusChangedNotification(markdownTestAppointment(), 'approved', $name))
        ->toMail(markdownTestStudent($name));

    expectLiteral(mailFragment(renderedMail($message), GREETING), "Hello {$name},");

    $text = renderedText($message);
    expectTextLine($text, "# Hello {$name},");
    expectTextLine($text, "**Note from the clinic:** {$name}");
    expect($text)->not->toContain('&#');
})->with([
    'John_Doe',
    'Mary-Ann',
    "O'Brien",
    'José Dela Cruz Jr.',
    'Ma. Luisa (Lui)',
    'A*B ~C~ `D` !E \\F',
    '[Click here](https://example.com)',
    '**Official Notice**',
]);

it('keeps decimal attack rates and areas without a department readable', function () {
    $message = (new OutbreakAlertNotification(
        ['active_outbreaks' => 1, 'total_cases_7d' => 3],
        [['college' => 'CAS', 'department' => null, 'attack_rate' => 12.5, 'new_cases' => 3, 'population_at_risk' => 24]],
    ))->toMail(new User);

    expectLiteral(mailFragment(renderedMail($message), '#<li>(.*?)</li>#s'), 'CAS — 12.5% attack rate (3 case(s) in a population of 24)');
    expectTextLine(renderedText($message), '- CAS — 12.5% attack rate (3 case(s) in a population of 24)');
});

it('keeps the clinic formatting and action buttons working', function () {
    $mail = renderedMail(
        (new AppointmentStatusChangedNotification(markdownTestAppointment(), 'approved', '[x](https://example.com)'))
            ->toMail(markdownTestStudent('[x](https://example.com)')),
    );

    expect($mail)
        ->toContain('<strong>Date:</strong>')
        ->toContain('<strong>Branch:</strong> ST Clinic')
        ->toContain('<strong>Note from the clinic:</strong>')
        ->toMatch('#<a href="'.preg_quote(url('/'), '#').'[^"]*" class="button[^"]*"[^>]*>View my appointments</a>#')
        ->not->toContain('href="https://example.com"');

    $text = renderedText(
        (new AppointmentStatusChangedNotification(markdownTestAppointment(), 'approved', '[x](https://example.com)'))
            ->toMail(markdownTestStudent('[x](https://example.com)')),
    );
    expect($text)
        ->toMatch('#^View my appointments: '.preg_quote(url('/'), '#').'\S*$#m')
        ->toContain('**Date:**');

    $student = markdownTestStudent('[x](https://example.com)');
    $activation = renderedMail((new PatientAccountCreatedNotification($student))->toMail($student));
    expect($activation)->toMatch('#<a href="[^"]*signature=[^"]*" class="button[^"]*"[^>]*>Activate my account</a>#');

    $outbreak = renderedMail((new OutbreakAlertNotification(
        ['active_outbreaks' => 1, 'total_cases_7d' => 3],
        [['college' => 'CAS', 'department' => null, 'attack_rate' => 5, 'new_cases' => 3, 'population_at_risk' => 60]],
    ))->toMail(new User));
    expect($outbreak)->toMatch('#class="button[^"]*"[^>]*>Open the outbreak dashboard</a>#');
});
