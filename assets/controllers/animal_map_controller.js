import { Controller } from '@hotwired/stimulus';
import L from 'leaflet';
import 'leaflet/dist/leaflet.min.css';
import 'leaflet.markercluster/dist/MarkerCluster.css';
import 'leaflet.markercluster/dist/MarkerCluster.Default.css';

/*
 * Map of the search results (#38): OpenStreetMap tiles, clustered markers,
 * a small card per animal. Loads the same search as GeoJSON.
 */
export default class extends Controller {
    static targets = ['map', 'status'];
    static values = { url: String };

    async connect() {
        // The cluster plugin is a classic script that extends the global L.
        window.L = L;
        await import('leaflet.markercluster');

        this.map = L.map(this.mapTarget, { scrollWheelZoom: false }).setView([46.6, 2.4], 6); // France
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 18,
            attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>',
        }).addTo(this.map);

        const response = await fetch(this.urlValue, { headers: { Accept: 'application/geo+json' } });
        const data = await response.json();
        this.show(data);
    }

    disconnect() {
        this.map?.remove();
    }

    show(data) {
        const icon = L.divIcon({ className: 'aaf-map-pin', html: '<span aria-hidden="true">🐾</span>', iconSize: [32, 32], iconAnchor: [16, 30], popupAnchor: [0, -26] });
        const cluster = L.markerClusterGroup({ showCoverageOnHover: false });
        for (const feature of data.features) {
            const [lng, lat] = feature.geometry.coordinates;
            const marker = L.marker([lat, lng], { icon, title: feature.properties.name, alt: feature.properties.name, keyboard: true });
            marker.bindPopup(() => this.card(feature.properties));
            cluster.addLayer(marker);
        }
        this.map.addLayer(cluster);

        if (data.center) {
            const center = [data.center.lat, data.center.lng];
            L.circle(center, { radius: data.center.radiusKm * 1000, color: '#c0532b', weight: 1, fillOpacity: 0.05, interactive: false }).addTo(this.map);
            this.map.fitBounds(L.latLng(center).toBounds(data.center.radiusKm * 2000));
        } else if (data.features.length > 0) {
            this.map.fitBounds(cluster.getBounds(), { padding: [30, 30], maxZoom: 12 });
        }

        const count = data.features.length;
        this.statusTarget.textContent = count === 0
            ? 'Aucun animal localisé pour ces critères.'
            : `${count} animal${count > 1 ? 'aux' : ''} sur la carte${data.truncated ? ' (les plus récents ; affine ta recherche pour voir les autres)' : ''}.`;
    }

    card(animal) {
        const card = document.createElement('a');
        card.href = animal.url;
        card.className = 'aaf-map-card d-flex gap-2 align-items-center text-decoration-none';
        if (animal.photo) {
            const img = document.createElement('img');
            img.src = animal.photo;
            img.alt = '';
            img.width = 64;
            img.height = 64;
            img.style.objectFit = 'cover';
            img.style.borderRadius = '8px';
            card.append(img);
        }
        const text = document.createElement('span');
        const name = document.createElement('strong');
        name.textContent = animal.name;
        const meta = document.createElement('span');
        meta.className = 'd-block small text-muted';
        meta.textContent = [animal.species, animal.city].filter(Boolean).join(' · ');
        text.append(name, meta);
        card.append(text);

        return card;
    }
}
