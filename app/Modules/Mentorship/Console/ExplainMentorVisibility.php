<?php

namespace App\Modules\Mentorship\Console;

use App\Models\User;
use App\Modules\Mentorship\Models\MentorProfile;
use App\Modules\Mentorship\Support\MentorMatches;
use App\Modules\Mentorship\Support\MentorVetting;
use Illuminate\Console\Command;

/**
 * QA 23 Dec: why a mentor does or does not show for students, and, given a student, where the mentor ranks for them.
 * Read-only; for the test server and support.
 */
class ExplainMentorVisibility extends Command
{
    protected $signature = 'mentor:visibility {mentor : Mentor email or part of the name} {student? : Student email, to see the ranking for them}';

    protected $description = 'Explain why a mentor is or is not shown to students';

    public function handle(): int
    {
        $mentor = $this->find((string) $this->argument('mentor'));
        if ($mentor === null) {
            $this->error('No such mentor.');

            return self::FAILURE;
        }
        $this->line("Mentor: {$mentor->name} <{$mentor->email}>");
        $missing = MentorVetting::toBeShown($mentor);
        if ($missing === []) {
            $this->info('Listed: students can see this mentor.');
        } else {
            $this->warn('Not listed. Still to do:');
            foreach ($missing as $m) {
                $this->line(" - {$m['label']}: {$m['hint']}");
            }
        }

        if (($email = $this->argument('student')) !== null) {
            $student = User::where('email', $email)->first();
            $team = $student !== null ? MentorMatches::teamFor($student) : null;
            if ($student === null || $team === null) {
                $this->error('No such student, or the student has no idea team yet (it is made when they open Mentors for you).');

                return self::FAILURE;
            }
            $profile = MentorProfile::where('user_id', $mentor->id)->first();
            $list = MentorMatches::for($student, $team);
            $at = array_search($profile?->id, array_column($list, 'id'), true);
            $this->line("Student: {$student->name}, idea in ".($team->sector ?? 'no industry').'.');
            $this->line($at === false ? 'Not among the '.count($list).' mentors this student sees.'
                : 'Shown at position '.($at + 1).' of '.count($list).', match '.$list[$at]['match']['score'].'%, can apply: '.($list[$at]['canApply'] ? 'yes' : 'no').'.');
        }

        return self::SUCCESS;
    }

    private function find(string $who): ?User
    {
        return User::role('mentor')->where(fn ($q) => $q->where('email', $who)->orWhere('name', 'like', '%'.$who.'%'))->latest('id')->first();
    }
}
