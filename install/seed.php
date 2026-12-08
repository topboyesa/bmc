<?php
defined('BMC') || exit;

/**
 * Starting content: the galleries that were hard-coded in the old index.html,
 * with the photos already in /images and their descriptions.
 */
function seed_galleries(): array
{
    return [
        ['slug' => 'hero', 'kind' => 'hero', 'title' => 'Welcome banner', 'blurb' => null, 'sort' => 0, 'photos' => [
            ['elders.jpg', 'Church elders'],
            ['men.jpg', "Men's fellowship"],
            ['women.jpg', "Women's fellowship"],
            ['youth.jpg', 'Youth fellowship'],
            ['sundaySchool.jpg', 'Sunday school class'],
        ]],
        ['slug' => 'life', 'kind' => 'gallery', 'title' => 'Inside our gatherings', 'blurb' => null, 'sort' => 0, 'photos' => [
            ['sermon2.jpg', 'The word being preached during a Sunday service'],
            ['congregation.jpg', 'The congregation gathered in worship'],
            ['sermon.jpg', 'A message being delivered from the pulpit'],
            ['sermon3.jpg', 'A moment of preaching during service'],
            ['sundaySchoolPerform.jpg', 'Sunday school children performing'],
            ['congregation2.jpg', 'Members of the congregation together'],
        ]],
        ['slug' => 'groups', 'kind' => 'ministry', 'title' => 'Groups', 'sort' => 1,
         'blurb' => 'Elders, men, women, youth, and Sunday school — different generations, one family.', 'photos' => [
            ['elders.jpg', 'Church elders'],
            ['men.jpg', "Men's fellowship"],
            ['women.jpg', "Women's fellowship"],
            ['youth.jpg', 'Youth fellowship'],
            ['sundaySchool.jpg', 'Sunday school class'],
        ]],
        ['slug' => 'homecells', 'kind' => 'ministry', 'title' => 'Home Cells', 'sort' => 2,
         'blurb' => "Gather with brethren from your area at a member's home for a once-a-week service during the week.", 'photos' => [
            ['homeCellLeaders.jpg', 'Home cell leaders'],
            ['homeCell.jpg', 'A home cell meeting'],
            ['homeCell2.jpg', 'A home cell meeting'],
            ['homeCell3.jpg', 'A home cell meeting'],
            ['homeCell4.jpg', 'A home cell meeting'],
            ['homeCell5.jpg', 'A home cell meeting'],
            ['homeCell6.jpg', 'A home cell meeting'],
        ]],
        ['slug' => 'praise', 'kind' => 'ministry', 'title' => 'Praise & Worship', 'sort' => 3,
         'blurb' => 'Sing and dance for the Lord — leading the congregation into worship every week.', 'photos' => [
            ['praiseTeam.jpg', 'Praise and worship team leading service'],
            ['praiseTeam2.jpg', 'Praise and worship team leading service'],
        ]],
        ['slug' => 'deacons', 'kind' => 'ministry', 'title' => 'Deacons', 'sort' => 4,
         'blurb' => "Our members serve in many roles — from treasury to ushering to leading our women's ministry.", 'photos' => [
            ['treasury.jpg', 'Treasury team'],
            ['treasury2.jpg', 'Treasury team'],
            ['treasury3.jpg', 'Treasury team'],
            ['ushers.jpg', 'Ushering team'],
            ['womenLeaders.jpg', "Women's ministry leaders"],
        ]],
        ['slug' => 'sundayschool', 'kind' => 'ministry', 'title' => 'Sunday School', 'sort' => 5,
         'blurb' => '"Teach a child in the ways, and he shall not depart from it." Building strong foundations from an early age.', 'photos' => [
            ['sundaySchool.jpg', 'Sunday school class'],
            ['sundaySchoolPerform.jpg', 'Sunday school performance'],
            ['sundayschoolperform2.jpg', 'Sunday school performance'],
            ['sundaySchoolPerform3.jpg', 'Sunday school performance'],
            ['sundaySchoolPerform4.jpg', 'Sunday school performance'],
            ['sundaySchoolPerform5.jpg', 'Sunday school performance'],
            ['sundaySchoolPerform6.jpg', 'Sunday school performance'],
        ]],
        ['slug' => 'mpesa', 'kind' => 'poster', 'title' => 'M-Pesa poster', 'blurb' => null, 'sort' => 0, 'photos' => [
            ['mpesa-paybill.jpg', 'M-Pesa Buy Goods poster: Paybill/Business No. 247247, Account No. 137608, Account Name Lawrence, Selpha & Clementine'],
        ]],
    ];
}

/**
 * Sample projects so the charts have something to show on a fresh install.
 * They are flagged is_sample = 1 and can be removed in one click from the dashboard.
 */
function seed_sample_projects(): array
{
    return [
        ['title' => 'Sanctuary roof replacement', 'goal' => 1500000, 'status' => 'ongoing', 'photo' => 'congregation.jpg',
         'summary' => 'New iron sheets and trusses over the main sanctuary before the long rains, so Sunday service stays dry.',
         'months_ago_start' => 9, 'target_months' => 7, 'monthly' => [52000, 61000, 48000, 75000, 66000, 58000, 93000, 71000, 64000, 55000]],
        ['title' => 'Sunday school classroom', 'goal' => 650000, 'status' => 'ongoing', 'photo' => 'sundaySchool.jpg',
         'summary' => 'A two-room block beside the church for the children’s classes, with desks and a small store.',
         'months_ago_start' => 7, 'target_months' => 4, 'monthly' => [38000, 72000, 54000, 61000, 88000, 69000, 47000, 26000]],
        ['title' => 'Borehole for the church compound', 'goal' => 480000, 'status' => 'ongoing', 'photo' => 'homeCell2.jpg',
         'summary' => 'Clean water for the church, the Sunday school and the neighbours who draw from our tap.',
         'months_ago_start' => 4, 'target_months' => 10, 'monthly' => [21000, 46000, 33000, 28000, 24000]],
        ['title' => 'New sound system', 'goal' => 280000, 'status' => 'completed', 'photo' => 'praiseTeam2.jpg',
         'summary' => 'Speakers, a mixer and wireless microphones for the praise team. Fully paid for and in use every Sunday.',
         'months_ago_start' => 11, 'target_months' => null, 'monthly' => [64000, 71000, 58000, 49000, 38000]],
    ];
}
