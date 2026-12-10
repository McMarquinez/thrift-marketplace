<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    @include('storefront.partials.head', ['pageTitle' => 'Privacy Policy', 'metaDescription' => 'How '.$store['name'].' collects, uses and protects your personal information.'])
</head>
<body class="storefront-body">
<div id="privacyPage">
    @include('storefront.partials.nav')

    <main class="section section-tight">
        <div class="container narrow">
            <article class="card legal-doc">
                <p class="eyebrow">Legal</p>
                <h1 class="page-title">Privacy Policy</h1>
                <p class="legal-updated">Last updated {{ $store['policiesUpdated'] }}</p>

                <p>
                    This policy explains what personal information {{ $store['name'] }} collects when you use this website,
                    why we need it, and what you can ask us to do with it. We follow the Data Privacy Act of 2012
                    (Republic Act No. 10173). In short: we only collect what we need to get your order to you,
                    and we never sell your information.
                </p>

                <h2>Who we are</h2>
                <p>{{ $store['name'] }} is responsible for your personal information. You can reach us here:</p>
                @include('storefront.partials.legal-contact')

                <h2>What we collect</h2>
                <ul>
                    <li><strong>Your account:</strong> your name, email address and password. Passwords are stored scrambled (hashed), so nobody, including us, can read them.</li>
                    <li><strong>Your orders:</strong> the name, email, mobile number and delivery address you enter at checkout, what you bought, the delivery method you chose and any notes you add.</li>
                    <li><strong>Your payments:</strong> the amount, date, GCash reference number and payment screenshot you give us so we can match your payment. Only our staff can see your screenshot. We never ask for and never see your GCash PIN, password or one-time codes.</li>
                    <li><strong>Messages:</strong> anything you send us through Contact Us.</li>
                    <li><strong>Drop alerts:</strong> if you tap "Notify me", the email address you give us and which item you were looking at. We don't ask for your mobile number for drop alerts.</li>
                    <li><strong>Rewards points:</strong> the points you earn and spend, and the orders they came from.</li>
                    <li><strong>Technical data:</strong> cookies that keep you logged in and remember your cart, and basic server logs (such as your IP address and browser) that help us keep the site secure. We don't use advertising or tracking cookies.</li>
                </ul>

                <h2>Why we use it</h2>
                <ul>
                    <li>To process, confirm and deliver your orders, or prepare them for pickup or shipping.</li>
                    <li>To check your payments and give refunds.</li>
                    <li>To contact you about your order and to answer your messages.</li>
                    <li>To run your rewards points and apply promo codes.</li>
                    <li>To keep your account and the website secure and to prevent fraud.</li>
                    <li>To keep the business records required by law, such as tax records.</li>
                </ul>
                <p>
                    We only send you news about new drops if you sign up for drop alerts. Drop alerts come by email
                    only, never by text or chat, and every alert has an unsubscribe link. We never use the mobile number
                    from your orders for drop alerts or other marketing.
                </p>

                <h2>Who we share it with</h2>
                <p>We don't sell or rent your personal information. We only share what is needed with:</p>
                <ul>
                    <li><strong>Couriers</strong>, when your order is shipped: your name, mobile number and delivery address.</li>
                    <li><strong>Service providers</strong> who run parts of the website for us, such as web hosting and email. They may only use your information to provide that service.</li>
                    <li><strong>Government authorities</strong>, when the law requires it.</li>
                </ul>

                <h2>How long we keep it</h2>
                <ul>
                    <li>Order and payment records: for as long as Philippine tax and business rules require us to keep them.</li>
                    <li>Your account: until you ask us to close it.</li>
                    <li>Contact Us messages: up to one year after the conversation ends.</li>
                    <li>Drop alert sign-ups: until you unsubscribe. After that we keep only a note that you unsubscribed, so we never email you by mistake.</li>
                </ul>
                <p>After that, we delete the information or make sure it can no longer identify you.</p>

                <h2>How we protect it</h2>
                <p>
                    The website uses a secure (HTTPS) connection, passwords are hashed, and only the people who run
                    {{ $store['name'] }} can see order details in the admin. No system is perfectly secure, but if a
                    breach ever affects your information, we will tell you and the National Privacy Commission as the law requires.
                </p>

                <h2>Your rights</h2>
                <p>Under the Data Privacy Act you have the right to:</p>
                <ul>
                    <li>be told how your information is used (this page);</li>
                    <li>see the information we hold about you;</li>
                    <li>have wrong or incomplete information corrected;</li>
                    <li>ask us to delete or stop using it, unless we must keep it by law (for example, tax records);</li>
                    <li>object to how we use it, and get a copy of it in a common format;</li>
                    <li>file a complaint with the <a href="https://privacy.gov.ph" target="_blank" rel="noopener">National Privacy Commission</a>.</li>
                </ul>
                <p>To use any of these rights, contact us using the details above. We'll reply within 15 days.</p>

                <h2>Children</h2>
                <p>This website is meant for adults. If you are under 18, please ask a parent or guardian to order for you.</p>

                <h2>Changes to this policy</h2>
                <p>
                    If we change this policy, we'll update the date at the top of this page. If a change affects
                    how we use information you already gave us, we'll let you know before it takes effect.
                </p>

                <p class="legal-see-also">See also our <a href="{{ route('storefront.terms') }}">Terms &amp; Conditions</a>.</p>
            </article>
        </div>
    </main>

    @include('storefront.partials.footer')
</div>
</body>
</html>
