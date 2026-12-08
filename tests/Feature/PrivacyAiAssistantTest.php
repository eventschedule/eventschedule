<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Support messages are answered with an AI assistant's help, and it checks accounts for abuse. The
 * policy used to say Anthropic received nothing anybody wrote, and the chat "A real person, not a bot".
 */
class PrivacyAiAssistantTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_policy_says_what_the_assistant_reads_and_may_decide(): void
    {
        $html = preg_replace('/\s+/', ' ', html_entity_decode($this->get('/privacy')->assertOk()->getContent(), ENT_QUOTES));

        $this->assertStringContainsString('We also use an AI assistant, Claude from Anthropic, to help run the service.', $html);
        $this->assertStringContainsString('It receives what a task needs: the support message being answered', $html);
        $this->assertStringContainsString('write to us and a person will review it', $html);
        $this->assertStringNotContainsString('or anything you wrote', $html);
        $this->assertStringNotContainsString('. No decision about you is made by automated means alone', $html);
    }

    public function test_the_chat_says_so_too(): void
    {
        $widget = file_get_contents(resource_path('js/components/SupportChatWidget.vue'));

        $this->assertStringContainsString('We use AI to help answer', $widget);
        $this->assertStringNotContainsString('not a bot', $widget);
        $this->assertStringContainsString('We use AI to help answer', file_get_contents(resource_path('views/partials/support-chat-widget.blade.php')));
    }
}
