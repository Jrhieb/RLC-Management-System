<?php

$featuredPost = 'https://www.facebook.com/risenlordchurchofficial/posts/pfbid02sX1QQMUTjSfJpkLpykbopr6bcUhF8kmMMiYqVwqVDa387KVUmkVmi8sXn4yANAJal';

return [
    'featured_post_url' => $featuredPost,
    'title' => env('PUBLIC_ACTIVITY_TITLE'),
    'description' => env('PUBLIC_ACTIVITY_DESCRIPTION'),
    'poster_url' => env('PUBLIC_ACTIVITY_POSTER_URL'),
    'join_url' => env('PUBLIC_ACTIVITY_JOIN_URL'),
    'post_url' => env('PUBLIC_ACTIVITY_POST_URL'),
];
