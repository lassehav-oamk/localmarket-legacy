'use strict';

const form = document.querySelector('#search');
const results = document.querySelector('#results');
const message = document.querySelector('#status');
const euros = new Intl.NumberFormat('fi-FI', { style: 'currency', currency: 'EUR' });
const date = new Intl.DateTimeFormat('fi-FI', { timeZone: 'UTC' });
const conditions = {};
for (const option of form.elements.condition.options) {
    conditions[option.value] = option.textContent;
}

function card(item) {
    const row = document.createElement('li');
    const link = document.createElement('a');
    link.href = '/listing.php?id=' + item.id;
    const photo = document.createElement('img');
    photo.alt = '';
    photo.loading = 'lazy';
    photo.src = item.thumbnail;
    const title = document.createElement('h2');
    title.textContent = item.title;
    const price = document.createElement('strong');
    price.textContent = euros.format(item.price_cents / 100);
    const detail = document.createElement('p');
    detail.textContent = item.category + ' · ' + conditions[item.condition];
    const location = document.createElement('p');
    location.textContent = item.city + ' · ' + date.format(new Date(item.created_at));
    link.append(photo, title, price, detail, location);
    row.append(link);
    return row;
}

async function search() {
    const params = new URLSearchParams(new FormData(form));
    const city = form.elements.city_id.selectedOptions[0];
    params.delete('city_id');
    results.replaceChildren();
    if (city.value) {
        params.set('lat', city.dataset.lat);
        params.set('lon', city.dataset.lon);
        params.set('radius_km', params.get('radius_km') || '0');
    } else if (params.get('radius_km')) {
        message.textContent = 'Valitse kaupunki, josta etäisyys lasketaan.';
        return;
    }
    for (const name of ['min_price', 'max_price']) {
        if (params.get(name)) {
            params.set(name, Math.round(Number(params.get(name)) * 100));
        }
    }

    const button = form.querySelector('button');
    button.disabled = true;
    message.textContent = 'Haetaan ilmoituksia…';
    try {
        const response = await fetch(form.action + '?' + params);
        const data = await response.json();
        if (!response.ok || !data.ok) {
            message.textContent = data.error;
            return;
        }
        const count = data.items.length;
        if (!count) {
            message.textContent = 'Ei ilmoituksia näillä hakuehdoilla. Kokeile toista hakua.';
            return;
        }
        const list = document.createDocumentFragment();
        for (const item of data.items) {
            list.append(card(item));
        }
        results.append(list);
        message.textContent = count === 1 ? '1 ilmoitus' : count + ' ilmoitusta';
    } catch {
        message.textContent = 'Haku epäonnistui. Yritä uudelleen.';
    } finally {
        button.disabled = false;
    }
}

form.addEventListener('submit', event => {
    event.preventDefault();
    search();
});
search();
