<?php

namespace Tests\Feature\Play;

use App\Models\Poll;
use App\Models\PollComment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ปุ่มในเมนูและความเห็นของการ์ดโพล: ปิดโพล และแก้ไข/ลบความเห็น
 */
class PollCardButtonsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $voter;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->create(['pp' => 1000]);
        $this->voter = User::factory()->create(['pp' => 1000]);
    }

    private function poll(array $attributes = []): Poll
    {
        $poll = Poll::create($attributes + [
            'user_id' => $this->owner->id, 'title' => 'เลือกอะไรดี', 'start_date' => now()->subHour(), 'end_date' => now()->addDay(),
            'is_active' => true, 'max_votes' => 10, 'points_pool' => 100, 'points_per_vote' => 10, 'points_distributed' => 0,
        ]);
        $poll->options()->createMany([['text' => 'ก', 'position' => 0], ['text' => 'ข', 'position' => 1]]);

        return $poll->fresh();
    }

    private function vote(Poll $poll, User $user)
    {
        return $this->actingAs($user, 'api')->postJson('/api/polls/vote', ['poll_id' => $poll->id, 'option_id' => $poll->options()->first()->id]);
    }

    public function test_the_owner_closes_a_poll_and_nobody_can_vote_after_that(): void
    {
        $poll = $this->poll();
        $this->vote($poll, $this->voter)->assertOk();

        $this->actingAs($this->owner, 'api')->postJson("/api/polls/{$poll->id}/close")
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('poll.id', $poll->id)
            ->assertJsonPath('poll.is_ended', true)
            ->assertJsonPath('poll.time_remaining', null)
            ->assertJsonPath('poll.total_votes', 1);

        $this->vote($poll, $this->owner)->assertStatus(422)->assertJsonPath('message', 'โพลนี้สิ้นสุดแล้ว');
        $this->assertDatabaseCount('poll_votes', 1);
    }

    /** แต้มรางวัลที่แจกไม่หมดไม่คืนเจ้าของ เหมือนโพลที่หมดเวลาเอง */
    public function test_closing_does_not_move_any_points(): void
    {
        $poll = $this->poll();

        $this->actingAs($this->owner, 'api')->postJson("/api/polls/{$poll->id}/close")->assertOk();

        $this->assertSame(1000, (int) $this->owner->fresh()->pp);
        $this->assertSame([100, 0], [$poll->fresh()->points_pool, $poll->fresh()->points_distributed]);
        $this->assertDatabaseMissing('points_transactions', ['user_id' => $this->owner->id]);
    }

    public function test_only_the_owner_can_close_a_poll(): void
    {
        $poll = $this->poll();

        $this->postJson("/api/polls/{$poll->id}/close")->assertUnauthorized();
        $this->actingAs($this->voter, 'api')->postJson("/api/polls/{$poll->id}/close")->assertForbidden();

        $this->assertTrue($poll->fresh()->end_date->equalTo($poll->end_date));
        $this->vote($poll, $this->voter)->assertOk();
    }

    public function test_closing_an_ended_poll_keeps_its_real_end_time(): void
    {
        $poll = $this->poll(['end_date' => now()->subMinutes(30)]);

        $this->actingAs($this->owner, 'api')->postJson("/api/polls/{$poll->id}/close")->assertOk()->assertJsonPath('poll.is_ended', true);

        $this->assertTrue($poll->fresh()->end_date->equalTo($poll->end_date));
    }

    /** หนึ่งคนโหวตได้ข้อเดียว จึงไม่รับการสร้างโพลแบบเลือกหลายข้อ */
    public function test_a_new_poll_is_always_single_choice(): void
    {
        $this->actingAs($this->owner, 'api')
            ->postJson('/api/polls', ['question' => 'เลือกอะไรดี', 'options' => ['ก', 'ข'], 'duration' => 24, 'is_multiple' => true])
            ->assertCreated()
            ->assertJsonPath('poll.is_multiple', false);

        $this->assertFalse(Poll::sole()->is_multiple_choice);
    }

    public function test_the_writer_or_the_poll_owner_deletes_a_comment(): void
    {
        $poll = $this->poll();
        $comment = fn () => PollComment::create(['poll_id' => $poll->id, 'user_id' => $this->voter->id, 'content' => 'ความเห็น']);
        [$first, $second, $third] = [$comment(), $comment(), $comment()];

        $this->actingAs(User::factory()->create(), 'api')->deleteJson("/api/poll_comments/{$first->id}")->assertForbidden();
        $this->actingAs($this->voter, 'api')->deleteJson("/api/poll_comments/{$first->id}")->assertOk()->assertJsonPath('success', true);
        $this->actingAs($this->owner, 'api')->deleteJson("/api/poll_comments/{$second->id}")->assertOk();

        $this->assertSame([$third->id], PollComment::pluck('id')->all());
    }

    public function test_only_the_writer_edits_a_comment(): void
    {
        $comment = PollComment::create(['poll_id' => $this->poll()->id, 'user_id' => $this->voter->id, 'content' => 'เดิม']);

        $this->actingAs($this->owner, 'api')->patchJson("/api/poll_comments/{$comment->id}", ['content' => 'ใหม่'])->assertForbidden();
        $this->actingAs($this->voter, 'api')->patchJson("/api/poll_comments/{$comment->id}", ['content' => 'ใหม่'])
            ->assertOk()->assertJsonPath('comment.content', 'ใหม่');

        $this->assertSame('ใหม่', $comment->fresh()->content);
    }
}
