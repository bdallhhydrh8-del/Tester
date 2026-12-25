<?php

namespace App\Services\Results;

/**
 * Everything the results pages read from the database, as plain arrays.
 * Privacy rule: no implementation may return a tester's name or phone, only tester_number.
 */
interface ResultsDataSource
{
    /** @return array{id:int, name:string, type:string, status:string}|null  null = unknown project */
    public function projectHeader(int $project): ?array;

    /** Ordered by position. Removed cards are included, flagged, so old answers keep their card. */
    public function cards(int $project): array; // [{card_id, position, title, instructions, removed}]

    /**
     * One row per attempt (FR-I10).
     *
     * @param  array{device_type?:string, tester_status?:string, invitation_id?:int}  $filters
     * @return array<int, array{access_id:int, tester_number:?int, attempt:int, link_name:?string, invitation_id:?int, status:string, device_type:?string, browser:?string, os:?string, started_at:?string, finished_at:?string}>
     */
    public function accesses(int $project, array $filters = []): array;

    /**
     * Every response of the matching attempts, submitted or running.
     *
     * @return array<int, array{id:int, access_id:int, tester_number:?int, attempt:int, link_name:?string, card_id:?int, card_position:int, card_title:?string, instructions:string, questions:array, submitted:bool, duration_seconds:?int, success:?bool, ease:?int, notes:?string, custom_answers:array, problem_reason:?string, problem_description:?string, issue_id:?int}>
     */
    public function answers(int $project, array $filters = []): array;

    /**
     * One attempt with its answers (plus file_ids). Without $accessId: the tester's latest attempt.
     *
     * @return array{access: array, answers: array}|null null = no such tester or attempt in this project
     */
    public function testerAnswers(int $project, int $number, ?int $accessId = null): ?array;

    /** @return array<int, array{id:int, tester_number:?int, attempt:?int, card_position:?int, card_title:?string, reason:string, description:?string, status:string, merged_into_id:?int, created_at:?string}> */
    public function issues(int $project): array;

    /** @return array{live:int, disabled:int, done:int, website:int, app:int} */
    public function overviewCounts(): array;

    public function testerCount(): int;

    /** @return array<int, array{id:int, name:string, type:string, status:string, testers:int}> newest first */
    public function recentProjects(int $limit): array;

    public function idleCapSeconds(): int;
}
