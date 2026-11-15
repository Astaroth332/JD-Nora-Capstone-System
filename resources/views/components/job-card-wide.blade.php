@props(['job'])
<x-panel class="flex gap-x-6">
    <div>
         <x-employer-logo :employer="$job->employer" />
    </div>

    <div class="flex-1 flex flex-col">
        <a href="" class="self-start text-sm text-gray-700">{{ $job->employer->name1 }}</a>

        <h3 class="font-bold text-xl mt-3 group-hover:text-blue-800 font-bold text-xl transition-colors duration-300">
            <a href="{{ $job->url }}" target="blank">
                {{ $job->title }}
            </a>

        </h3>
        <p class="text-sm text-gray-400 mt-auto">{{ $job->schedule }} - {{ $job->salary }} per year</p>
    </div>

    <div>
        @foreach ($job->tags as $tag)
            <x-tag :$tag />
        @endforeach
    </div>


</x-panel>