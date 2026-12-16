'use strict';

const euros = new Intl.NumberFormat('fi-FI', { style: 'currency', currency: 'EUR' });

function recommendation(item) {
    const row = document.createElement('li');
    const link = document.createElement('a');
    link.href = '/listing.php?id=' + item.id;
    const title = document.createElement('h2');
    title.textContent = item.title;
    const details = document.createElement('p');
    details.textContent = item.category + ' · ' + item.city;
    const price = document.createElement('strong');
    price.textContent = euros.format(item.price_cents / 100);
    link.append(title, details, price);
    row.append(link);
    return row;
}

async function loadRecommendations() {
    const message = document.querySelector('#status');
    message.textContent = 'Haetaan suosituksia…';
    try {
        const response = await fetch('/ajax/recommendations.php');
        if (response.status === 401) {
            message.textContent = 'Istuntosi on päättynyt. Kirjaudu uudelleen.';
            document.querySelector('#login').hidden = false;
            return;
        }
        const data = await response.json();
        if (!response.ok || !data.ok) {
            throw new Error();
        }
        const count = data.items.length;
        if (!count) {
            message.textContent = 'Ei suosituksia tällä hetkellä.';
            return;
        }
        document.querySelector('#recommendations').append(...data.items.map(recommendation));
        message.textContent = count === 1 ? '1 suositus' : count + ' suositusta';
    } catch {
        message.textContent = 'Suositusten haku epäonnistui.';
        document.querySelector('#retry').hidden = false;
    }
}

loadRecommendations();
