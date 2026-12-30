<section id="free" class="py-12 bg-white">
    <div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8 text-center">
        <h2 class="text-3xl font-extrabold text-gray-900 sm:text-4xl">
            Setlix Is Free
        </h2>
        <p class="mt-4 text-lg text-gray-500">
            Setlix is a side project, not a business. Every feature is open to every band, with no trial and no subscription.
        </p>
        @if (config('app.support_url'))
            <p class="mt-4 text-lg text-gray-500">
                If it saves your band some hassle, you can buy me a coffee. It helps pay for the server. It's completely optional, and nothing is locked if you don't.
            </p>
            <a href="{{ config('app.support_url') }}" target="_blank" rel="noopener"
               class="mt-8 inline-flex items-center px-6 py-3 text-base font-medium rounded-md text-gray-900 bg-amber-300 hover:bg-amber-400">
                ☕ Buy me a coffee
            </a>
        @endif
    </div>
</section>
