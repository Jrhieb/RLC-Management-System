@props(['posts'])
<section id="featured-activities" class="activity-featured" hidden aria-label="Featured activities" aria-roledescription="carousel">
    <div class="feature-intro">
        <span>Featured Activities</span>
        <div aria-live="off" aria-atomic="true">
            <h2>{{ $posts[0]['title'] }}</h2>
            <p>{{ $posts[0]['summary'] }}</p>
        </div>
        <button type="button" class="feature-explore">View story <span><x-public.icon name="arrow" /></span></button>
    </div>
    <div class="feature-stage">
        @foreach ($posts as $post)
            <button type="button" class="feature-slide" data-feature="{{ $post['image'] }}" data-summary="{{ $post['summary'] }}">
                <img draggable="false" src="{{ asset('images/about-posts/'.$post['image']) }}" alt="{{ $post['title'] }}" loading="lazy">
            </button>
        @endforeach
    </div>
</section>
