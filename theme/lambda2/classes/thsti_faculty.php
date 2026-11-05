<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace theme_lambda2;

/**
 * Faculty of the BRIC-THSTI short courses on Regulatory Sciences and Medical Devices
 * (from "ACT-IVD_Faculty Bios.docx"). Photos are in theme/lambda2/pix/faculty/.
 *
 * Shown in "Faculty Profile" on course/course_overview.php and in full on course/faculty.php.
 *
 * @package   theme_lambda2
 * @copyright 2026 32Mins Digital Consultancy Services
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class thsti_faculty {

    /** Faculty in display order: slug => details. */
    const FACULTY = [
        'emilie-alirol' => [
            'name' => 'Dr. Emilie Alirol',
            'role' => 'Public-Private Partnerships Manager, OM Pharma',
            'photo' => 'alirol.jpg',
            'linkedin' => 'https://ch.linkedin.com/in/alirol',
            'bio' => [
                'Dr. Emilie Alirol is a global health and clinical research expert with extensive experience in infectious diseases, antimicrobial resistance, and the development of therapeutics and diagnostics. She currently serves as Public-Private Partnerships Manager at OM Pharma, where she supports collaboration across the public and private sectors to advance research, innovation, and public health initiatives.',
                'Previously, Emilie served as Senior Director of Clinical Affairs at FIND and led the sexually transmitted infections program at the Global Antibiotic Research & Development Partnership (GARDP). Her career also includes clinical research and trial management with Médecins Sans Frontières (MSF), focusing on infectious diseases in resource-limited settings. Emilie has also served as a member of Ethics Committees for several years, including six years as Vice-Chair of the WHO Ethics Review Committee.',
                'She holds a PhD in Molecular Biology from the University of Geneva and an MSc in Epidemiology from the London School of Hygiene & Tropical Medicine.',
            ],
        ],
        'kenneth-fuh' => [
            'name' => 'Dr. Kenneth Fuh',
            'role' => 'Regulatory affairs expert, IVDs, medical device software and AI/ML',
            'photo' => 'fuh.jpg',
            'linkedin' => 'https://www.linkedin.com/in/ken-fuh-876b1439a',
            'bio' => [
                'Dr. Kenneth Fuh is a global expert in regulatory affairs for in vitro diagnostics (IVDs), medical device software, and artificial intelligence/machine learning (AI/ML)-enabled technologies. He brings substantial experience as both a regulator and industry leader, assisting manufacturers in navigating regulatory requirements for the FDA, European Union Medical Device Regulation/In Vitro Diagnostic Regulation (EU MDR/IVDR), Health Canada, and other international frameworks. Dr. Fuh’s work encompasses the development of technical documentation, regulatory strategy, risk management, and cybersecurity assessments for advanced diagnostic and software-based technologies.',
                'Recognized for his expertise in AI/ML-driven devices, Dr. Fuh has served as a technical file assessor and senior product specialist for TÜV SÜD, contributed to the development and validation of oncology diagnostics, and frequently advises on regulatory readiness for innovative diagnostic solutions.',
            ],
        ],
        'robyn-meurant' => [
            'name' => 'Ms Robyn Meurant',
            'role' => 'Founder & Principal Consultant, ACT-IVD',
            'photo' => 'meurant.jpg',
            'linkedin' => 'https://www.linkedin.com/in/robyn-meurant-act-ivd',
            'bio' => [
                'Robyn Meurant is the founder and principal consultant of ACT-IVD, a consultancy dedicated to facilitating the market introduction of essential diagnostics by working closely with manufacturers, NGOs, United Nations bodies, and regulatory agencies. A medical scientist by training, Ms Meurant managed the two largest serology laboratories in Australia early in her career, earning the Distinguished Service Award from the Australian Society for Microbiology in 2009 for her contributions to laboratory science.',
                'In 2004, Ms Meurant became the regulator for IVDs at the Therapeutic Goods Administration (TGA), Australia’s regulatory authority. She later served as a senior technical officer for Prequalification of IVDs at the World Health Organization (WHO), where she led the development of international guidance for IVD manufacturers and helped establish the first Emergency Use and Listing Procedure for the WHO for all health products. After leaving WHO, she worked as the IVD Global Lead for regulatory services at NSF International, gaining a comprehensive perspective on regulation from the manufacturer’s standpoint.',
                'Ms Meurant founded ACT-IVD in August 2021, enabling her to pursue her passion for capacity building in IVD regulation. In 2022, she led a team within ACT-IVD to assist the WHO in developing the third High-Level Implementation for Pandemic Influenza. During the COVID-19 pandemic, she served as an expert on COVID IVDs for the University of Cambridge, UK. Ms Meurant currently serves as a member of the UK MHRA Expert Advisory Group for IVDs. She provides expert advice on IVD and medical device regulation to the South African Health Products Regulatory Authority (SAHPRA).',
            ],
        ],
    ];

    /** URL of a faculty member's photo. */
    public static function photo_url(string $slug): string {
        global $CFG;
        return $CFG->wwwroot . '/theme/lambda2/pix/faculty/' . self::FACULTY[$slug]['photo'];
    }
}
