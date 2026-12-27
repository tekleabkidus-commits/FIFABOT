<?php

declare(strict_types=1);

namespace App\Services\Bot;

/**
 * All fixed customer-facing message copy. Business-generated values stay in
 * placeholders; operators may edit the wording but not the accounting.
 * Broadcasts, automations and keyword-rule content have their own editors.
 */
final class BotMessageCatalog
{
    /** @return array<string,array{group:string,title:string,description:string,text:string,tokens:array,optional?:bool}> */
    public static function all(): array
    {
        return [
            'welcome' => [
                'group' => 'Welcome', 'title' => 'Welcome', 'description' => 'After someone presses Start or joins your channel.',
                'text' => "Welcome to FIFA Bot, {first_name}! ⚽\nUse the menu below to explore matches, promos and more.",
                'tokens' => ['first_name', 'referral_link'],
            ],
            'referral_promo' => [
                'group' => 'Welcome', 'title' => 'Invite reminder', 'description' => 'Right after the welcome, if you switch it on.',
                'text' => "🎁 Invite friends to FIFA Bot!\nYour personal referral link: {referral_link}",
                'tokens' => ['first_name', 'referral_link', 'reward_amount'], 'optional' => true,
            ],
            'join_gate' => [
                'group' => 'Welcome', 'title' => 'Join the channel', 'description' => 'Before anything else, when a channel is set.',
                'text' => "👋 One quick step first: join our channel.\nTap \"Join channel\", then \"I've joined ✅\".", 'tokens' => [],
            ],
            'main_menu' => [
                'group' => 'Welcome', 'title' => 'Main menu', 'description' => 'When someone opens the menu again.',
                'text' => 'Welcome to FIFA Bot. Choose a service:', 'tokens' => ['first_name'],
            ],
            'referral_overview' => [
                'group' => 'Invite friends', 'title' => 'Invite overview',
                'description' => 'When someone taps Referral.',
                'text' => "🎁 Invite friends, earn rewards\n\nYou get {reward_amount} ETB for every new friend who joins.\n\nBalance: {balance} ETB\nFriends invited: {referrals}\nFriends counted: {qualified}\nEarned so far: {earned} ETB\nWithdrawals: {withdrawals}",
                'tokens' => ['reward_amount', 'balance', 'referrals', 'qualified', 'earned', 'withdrawals'],
            ],
            'referral_link' => [
                'group' => 'Invite friends', 'title' => 'Invite link', 'description' => 'When someone asks for their link.',
                'text' => "🔗 Your invite link\n{referral_link}\n\nShare it with friends. You earn {reward_amount} ETB when a new friend joins our channel.\n\nInvited: {referrals} · Counted: {qualified}",
                'tokens' => ['referral_link', 'referrals', 'qualified', 'reward_amount'],
            ],
            'wallet_balance' => [
                'group' => 'Invite friends', 'title' => 'Balance', 'description' => 'When someone taps Balance.',
                'text' => "💰 Your balance: {balance} ETB\n\nEarned: {earned} ETB\nWithdrawn: {redeemed} ETB{status_note}",
                'tokens' => ['balance', 'earned', 'redeemed', 'status_note'],
            ],
            'referral_disabled' => [
                'group' => 'Invite friends', 'title' => 'Invites are off', 'description' => 'When rewards are switched off.',
                'text' => 'Invite rewards are not running right now.', 'tokens' => [],
            ],
            'referral_link_disabled' => [
                'group' => 'Invite friends', 'title' => 'No link right now', 'description' => 'When a link cannot be given.',
                'text' => 'Invite links are not available right now.', 'tokens' => [],
            ],
            'withdrawal_options' => [
                'group' => 'Rewards', 'title' => 'Choose an amount', 'description' => 'When someone taps Withdraw.',
                'text' => "🎟 Withdraw your rewards\n\nBalance: {balance} ETB\nPick an amount and you get a promo code. If codes run out, your balance stays the same.",
                'tokens' => ['balance'],
            ],
            'withdrawal_disabled' => [
                'group' => 'Rewards', 'title' => 'Withdrawals are off', 'description' => 'When withdrawals are switched off.',
                'text' => 'Withdrawals are not available right now.', 'tokens' => [],
            ],
            'withdrawal_issued' => [
                'group' => 'Rewards', 'title' => 'Here is your code', 'description' => 'Carries the promo code. Keep {code} in the text.',
                'text' => "✅ Your {amount} ETB promo code:\n{code}\n\nUse it in your {brand} account and keep it private. You can find it again under History.",
                'tokens' => ['amount', 'code', 'brand'],
            ],
            'withdrawal_no_stock' => [
                'group' => 'Rewards', 'title' => 'Out of codes', 'description' => 'The balance stays the same.',
                'text' => '⏳ {amount} ETB codes have run out for now. Please try again later. Your balance has not changed.',
                'tokens' => ['amount'],
            ],
            'withdrawal_insufficient' => [
                'group' => 'Rewards', 'title' => 'Balance too low', 'description' => 'When there is not enough to withdraw.',
                'text' => 'You need {amount} ETB for this. Invite more friends to earn it.', 'tokens' => ['amount'],
            ],
            'withdrawal_suspended' => [
                'group' => 'Rewards', 'title' => 'Wallet frozen', 'description' => 'When you froze the wallet.',
                'text' => 'Your rewards are being checked. Please contact support.', 'tokens' => [],
            ],
            'withdrawal_cooldown' => [
                'group' => 'Rewards', 'title' => 'Asked twice', 'description' => 'When someone asks again too quickly.',
                'text' => 'You just asked for a code. Look under History before asking for another one.', 'tokens' => [],
            ],
            'withdrawal_not_eligible' => [
                'group' => 'Rewards', 'title' => 'Not in the channel', 'description' => 'When someone left the channel.',
                'text' => 'Join our channel first, then withdraw your rewards.', 'tokens' => [],
            ],
            'withdrawal_unavailable' => [
                'group' => 'Rewards', 'title' => 'Amount not offered', 'description' => 'When the amount is switched off.',
                'text' => 'This amount is not available right now.', 'tokens' => [],
            ],
            'history' => [
                'group' => 'Rewards', 'title' => 'History', 'description' => 'The last five withdrawals. {entries} is the list.',
                'text' => "📜 Your last {count} withdrawals\n\n{entries}",
                'tokens' => ['count', 'entries'],
            ],
            'history_entry' => [
                'group' => 'Rewards', 'title' => 'One line of the history', 'description' => 'How each withdrawal looks in the list.',
                'text' => "#{id} — {amount} ETB ({status})\nCode: {code}\nDate: {date}",
                'tokens' => ['id', 'amount', 'status', 'code', 'date'],
            ],
            'history_empty' => [
                'group' => 'Rewards', 'title' => 'Empty history', 'description' => 'When there are no withdrawals.',
                'text' => 'No withdrawals yet.', 'tokens' => [],
            ],
            'external_open' => [
                'group' => 'Menu', 'title' => 'Open a link', 'description' => 'When someone taps Sport, Casino or Support.',
                'text' => 'Tap below to open {section}:', 'tokens' => ['section'],
            ],
            'external_unavailable' => [
                'group' => 'Menu', 'title' => 'Link missing', 'description' => 'When you have not set the link.',
                'text' => '{section} is coming soon.', 'tokens' => ['section'],
            ],
            'external_disabled' => [
                'group' => 'Menu', 'title' => 'Button is off', 'description' => 'When the button is hidden.',
                'text' => '{section} is not available right now.', 'tokens' => ['section'],
            ],
            'support_prompt' => [
                'group' => 'Menu', 'title' => 'Support', 'description' => 'When someone taps Support.',
                'text' => '💬 How can we help? Write your question here and our team will answer.', 'tokens' => [],
            ],
            'preferences_subscribed' => [
                'group' => 'Promotions', 'title' => 'Promotions on', 'description' => 'After /subscribe.',
                'text' => '✅ You will get our promotions. Use /preferences to choose what you receive.', 'tokens' => [],
            ],
            'preferences_unsubscribed' => [
                'group' => 'Promotions', 'title' => 'Promotions off', 'description' => 'After /stop.',
                'text' => 'You will not get promotions any more. Changed your mind? Send /subscribe.', 'tokens' => [],
            ],
            'preferences_saved' => [
                'group' => 'Promotions', 'title' => 'Choices saved', 'description' => 'After someone changes topics or how often.',
                'text' => '✅ Saved.', 'tokens' => [],
            ],
            'preferences_help' => [
                'group' => 'Promotions', 'title' => 'Choices', 'description' => 'After /preferences.',
                'text' => "Your messages, your choice:\n\n/stop: no more promotions\n/subscribe: get promotions\n/topics general,matches,offers,news\n/frequency 20: most promotions per day",
                'tokens' => [],
            ],
            'language_notice' => [
                'group' => 'Promotions', 'title' => 'Language', 'description' => 'After /language.',
                'text' => 'This bot uses English only.', 'tokens' => [],
            ],
        ];
    }

    public static function get(string $key): ?array
    {
        return self::all()[$key] ?? null;
    }

    public static function groups(): array
    {
        $result = [];
        foreach (self::all() as $key => $row) {
            $result[$row['group']][$key] = $row;
        }

        return $result;
    }
}
