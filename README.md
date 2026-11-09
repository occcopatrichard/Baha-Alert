## My system: BahaAlert: Flood Level Community Reports

**Developer:** Richard Copat Jr. (BSIT-3D)

### The problem in my own words
Low-lying puroks in Sambulawan experience rapid flooding during heavy rainfall, leaving residents stranded and struggling to coordinate help through disorganized group chats. Currently, emergency responders lack a unified, real-time dashboard to track where water levels are rising and how deep they are. BahaAlert solves this by providing a centralized reporting platform where community submissions feed directly into a live, verified map for faster disaster response.

### Roles
| Role | What they can do |
| --- | --- |
| Resident | Submit flood reports with depth levels, photos, and map pins, and view the live map of verified reports. |
| Barangay Responder | Verify incoming flood reports submitted within their respective barangay jurisdiction. |
| MDRRMO Staff | Manage areas, post official alert levels per area, and oversee overall system administration. |

### Resources (my database tables)
| Resource | Fields |
| --- | --- |
| Flood reports | id, user_id, area_id, depth_level, photo_url, map_pin, status, created_at |
| Areas | id, name, purok, description |
| Alert levels | id, area_id, level, message, posted_by, created_at |

### Key feature
A live map of recent verified reports that refreshes periodically to display current flood conditions. This must be strictly enforced on the PHP backend to guarantee that unverified or fraudulent reports are never exposed through the API endpoints.

### Rules (who can do what)
- Residents are restricted to submitting flood reports and viewing the public live map.
- Barangay responders can only verify or update reports assigned to their designated jurisdiction.
- Only authorized MDRRMO staff can create, update, or delete areas and post official alert levels.