<?php

namespace App\Modules\Ecosystem\Support;

/** Landing-page questions, written as direct answers (also published as FAQPage data). */
final class Faqs
{
    /** @return list<array{question: string, answer: string}> */
    public static function landing(): array
    {
        return [
            ['question' => 'What is Grassroots Enterprise?', 'answer' => 'Grassroots Enterprise is a South African platform where students and founders learn business basics, work with vetted mentors, and pitch to investors once their mentor approves the project.'],
            ['question' => 'Is it free for students?', 'answer' => 'Yes. Learning, mentoring, team workspaces and goal tracking are free for students, teams and mentors.'],
            ['question' => 'When can a team pitch to investors?', 'answer' => 'Only after the team\'s mentor marks the project complete and ready. Investors see mentor-approved, checked projects only.'],
            ['question' => 'Who can become a mentor?', 'answer' => 'Experienced people who pass identity and background checks and complete the Foundation course. Mentors choose which students and teams they guide.'],
            ['question' => 'Can learners under 18 join?', 'answer' => 'Yes, with a parent or guardian\'s consent. Sessions with under-18s are logged and mentors are background-checked.'],
            ['question' => 'Does it work on a small data bundle?', 'answer' => 'Yes. Courses have a low-data mode that replaces video with text, and codes and reminders are sent by WhatsApp or SMS.'],
            ['question' => 'How is my personal information protected?', 'answer' => 'We follow POPIA. Documents are stored privately, downloads use short-lived links, and you can download a copy of your data at any time.'],
        ];
    }
}
