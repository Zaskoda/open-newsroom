<?php

namespace App\Support;

/**
 * Is this about sports? The owner doesn't follow teams, so sports never reach the Broadcast or the attention lists.
 * Words, leagues and team nicknames (US, Mexico, the big European clubs). Players' names can't be listed; text that
 * comes with them (a news title) usually names the team. Pro wrestling and reality competitions count as noise too.
 */
class Sports
{
    // only words that mean sport: "draft", "score", "heat", "eagles", "chiefs", "survivor", "dynamite", city names
    // and the like are left out on purpose (they would drop real news: a heat wave, police chiefs, survivors)
    private const WORDS = '/\b(deportes?|liguilla|ncaa|volleyball|college football|march madness|fc|cf|nfl|nba|wnba|mlb|nhl|mls|ufc|wwe|aew|nascar|formula 1|liga ?mx|la liga|premier league|champions league|europa league|'
        .'copa (américa|america|libertadores|sudamericana|del rey|mx)|playoffs?|basketball|football|futbol|fútbol|soccer|hockey|baseball|softball|'
        .'tennis|golf|pga|cricket|rugby|wrestling|wrestlemania|olympics?|world cup|super bowl|stanley cup|world series|quarterback|touchdown|'
        .'head coach|halftime|transfer window|fantasy (football|baseball)|survivor ?\d\d|survivor (season|finale)|big brother|the bachelor(ette)?|'
        .'dancing with the stars)\b/iu';

    // team names that are not also ordinary words or cities
    private const TEAMS = '/\b(packers|steelers|seahawks|buccaneers|49ers|niners|bengals|broncos|cowboys|'
        .'celtics|knicks|76ers|sixers|cavaliers|pistons|nuggets|timberwolves|clippers|lakers|mavericks|'
        .'yankees|red sox|orioles|blue jays|white sox|astros|dodgers|phillies|diamondbacks|'
        .'bruins|red wings|canadiens|maple leafs|blue jackets|islanders|blackhawks|oilers|canucks|golden knights|'
        .'chivas|cruz azul|tigres uanl|rayados|santos laguna|xolos|necaxa|club américa|club america|club león|'
        .'real madrid|barça|atlético de madrid|manchester (united|city)|man (utd|united|city)|tottenham|bayern|psg|juventus|inter milan|ac milan)\b/iu';

    /** Joined-up hashtags: #aewdynamite, #nflsunday, #nbatwitter. */
    private const TAG = '/(?<![\p{L}])(aew|wwe|nfl|nba|nhl|mlb|ufc|mls|ncaa|liga ?mx)[\p{L}\d]+|^go[a-z]{2,12}go$/iu';   // #goavsgo, #gopackgo

    public static function is(?string ...$texts): bool
    {
        $t = implode(' ', array_filter($texts));

        return $t !== '' && (preg_match(self::WORDS, $t) === 1 || preg_match(self::TEAMS, $t) === 1 || preg_match(self::TAG, $t) === 1);
    }
}
