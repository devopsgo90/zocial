<?php

namespace App\Services\Moderation;

/**
 * Word lists per category (English + Indonesian). These catch explicit
 * vocabulary, not context, sarcasm or coded language; the review queue is
 * the remedy for misses and false positives (plan B.5 "Honest limits").
 *
 * Terms are normalized on use, so entries may be written naturally.
 */
final class Lexicon
{
    /**
     * @return array<string, list<string>>
     */
    public static function terms(): array
    {
        return [
            'sexual' => [
                'sexual', 'sex', 'porn', 'porno', 'pornography', 'porn site', 'nude', 'nudes',
                'nudity', 'erotic', 'erotik', 'explicit', 'sexting', 'onlyfans',
                'camgirl', 'camboy', 'xxx', 'ngentot', 'ngentod', 'joloh', 'peler',
                'memek', 'kontol', 'titit', 'pelir', 'nindiku', 'nuditas', 'telanjang',
            ],
            'nudity' => [
                'nude', 'nudes', 'nudity', 'nuditas', 'telanjang', 'bukal',
            ],
            'hate' => [
                'nigger', 'nigga', 'fag', 'faggot', 'kike', 'spic', 'wetback',
                'retard', 'tranny', 'white supremac', 'nazi', 'ethnic cleans',
                'banci', 'jenger', 'rasis',
            ],
            'harassment' => [
                'bodoh', 'goblok', 'dungu', 'tolol', 'idiot', 'stupid', 'moron',
                'clown', 'loser', 'asu', 'babi', 'beo', 'mental',
            ],
            'threats' => [
                'kill you', 'will kill', "i'll kill", 'i will kill', 'going to kill',
                'murder', 'shoot you', 'menembak', 'meledakkan', 'bomb', 'bombing',
                'explode', 'terrorist', 'hostage', 'ancaman', 'bunuh', 'nyakitin',
                'mematikan', 'mengancam', 'ancam bunuh',
            ],
            'dangerous' => [
                'explosive', 'firearm', 'machine gun', 'rifle', 'shotgun', 'grenade',
                'poison', 'suicide', 'self harm', 'self-harm', 'bunuh diri',
                'narkoba', 'shabu', 'sabu', 'ekstasi', 'heroin', 'senjata', 'senjata api', 'bom',
            ],
            'gambling' => [
                'judi', 'judol', 'togel', 'bandar', 'bandarq', 'domino99',
                'slot gacor', 'gacor', 'maxwin', 'scatter slot', 'situs judi',
                'judi online', 'casino online', 'roulette', 'blackjack', 'jackpot',
                'deposit pulsa', 'bonus new member', 'bet303', 'nagawin', 'pragamax',
                'online gambling', 'sportsbook', 'sbobet',
            ],
            'violence' => [
                'kekerasan', 'penganiayaan', 'aniaya', 'pemukulan', 'memukul',
                'menginjak', 'siksa', 'mutilasi', 'potong kepala', 'beheading',
                'torture', 'cruelty', 'bloodbath', 'mass shooting', 'bunuh',
                'berdarah-darah', 'mayat', 'premanism', 'begal', 'tawuran',
            ],
        ];
    }
}
