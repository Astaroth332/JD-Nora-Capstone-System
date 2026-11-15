<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pixel Position</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Hanken+Grotesk:wght@400;500;600&display=swap" rel="stylesheet">
    @vite(['resources/js/app.js', 'resources/css/app.css'])
</head>

<body class="bg-white text-black font-hanken pb-20">
    <div class="px-10">
        <nav class="flex justify-between items-center py-6 border-b border-white/20">
            <div>
                <a href="/">
                    <img src="{{ asset('images/logo.png') }}" alt="Logo">
                </a>
            </div>

            <div class="space-x-6 font-bold">
                <a href="#">Home</a>
                <a href="#">Services</a>
                <a href="#">Projects</a>
                <a href="#">Feedbacks</a>
                <a href="#">Contact</a>
                <a href="#">Announcements</a>
                <a href="#">About Us</a>
            </div>

            @auth
                <div class="space-x-6 font-bold flex">
                    <a href="/jobs/create">Post a Job</a>
                    <form action="/login" method="POST">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="cursor-pointer">Logout</button>
                    </form>
                </div>


            @endauth

            @guest
                <div class="space-x-6 font-bold">
                    <a href="/login">Sign In</a>
                    <a href="/register">Register</a>

                </div>
            @endguest
        </nav>
        <main class="mt-10 max-w-[986px] mx-auto">
            {{ $slot }}
        </main>
    </div>
</body>

</html>