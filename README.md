# AQ-Shuttle Web
Web-UI for ordering delivery robots

## Teutobots Project

Official Project Page <https://teutobots.de>

## Prerequisites

You need to have docker installed to run the demo. Download docker desktop from <https://www.docker.com/>

## Running the Demo

Clone the repo and run `docker compose up` in the workspace root folder.

## Components

### Mock Robot API

Based on the official Cartken API at <https://docs.cartken.com>

Available at localhost:8080 for debugging

### Web UI

Select a robot and a delivery target on the map

Available at <http://localhost:8081>

### Logging DB

phpMyAdmin instance at <http://localhost:8082>. Credentials in `docker-compose.yml`


### Acknowledgements

The AQ-Shuttle project was funded by the Ministry of the Environment, Nature Conservation and Transport of the State of North Rhine-Westphalia (MUNV). We gratefully acknowledge the support provided by the MUNV. This work was supported by the German Federal Ministry of Education and Research (BMBF) as part of the Career@BI project within the funding program "FH Personal" (03FHP106).

## References

- Altun, K., Eris, B., Halbrügge, M., Jungeblut, T., Naumann, R., Ottemeier, M.J., Öztürk, R. & Pascanovic, A. (2025), AQ-Shuttle: Eine Studie über autonome Quartiers-Shuttle mit Mobilstation in Bielefeld, In KI@HSBI2025 – Zukunft im Fokus, Bielefeld, Germany. doi: <https://doi.org/10.60802/sidas.2025.2>

- Kwossek, J.S., Eris, B., Bollien, M.S., Stegemann, M., Altun, K., Halbrügge, M., Jungeblut, T., Meyer, S.B. & Pascanovic, A. (2025), Autonomous District Shuttles for Last-Mile Delivery: Acceptance, Public Requirements, and Their Role in Urban Development. In HUMANIST Conference 2025, Chemnitz, Germany. doi: <https://doi.org/10.60687/2026-0043>

- Kwossek, J.S., Eris, B., Bollien, M.S., Altun, K., Pascanovic, A., Halbrügge, M., Stegemann, M., & Jungeblut, T. (2025), AQ-Shuttle: Autonomous Robots for Last Mile Delivery. In: Workshop on Autonomous Delivery and Service Robots on Pedestrian and Cycle Paths, Schkeuditz, Germany. <https://nbn-resolving.de/urn:nbn:de:bsz:105-qucosa2-981318>
